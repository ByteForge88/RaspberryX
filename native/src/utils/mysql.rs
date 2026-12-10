use std::collections::HashMap;
use std::panic::catch_unwind;
use std::path::PathBuf;
use std::slice;
use std::sync::OnceLock;
use std::time::Duration;

use mysql::consts::ColumnFlags;
use mysql::prelude::Queryable;
use mysql::{Conn, OptsBuilder, Params, SslOpts, TxOpts, Value as MySqlValue};
use serde::Deserialize;
use serde_json::{json, Value};

use super::database::{self, Result};

const MAX_REQUEST: usize = 1024 * 1024;
const MAX_ROWS: usize = 50_000;
const MAX_RESULT: usize = 8 * 1024 * 1024;

#[derive(Deserialize)]
struct Options {
    host: String,
    port: u16,
    user: String,
    password: String,
    database: String,
    tls: bool,
    ca: Option<PathBuf>,
}

#[derive(Deserialize)]
struct Request {
    transaction: bool,
    statements: Vec<Query>,
}

#[derive(Deserialize)]
struct Query {
    sql: String,
    params: Option<Value>,
}

static DATABASES: database::Registry<Conn, Options> = OnceLock::new();

#[no_mangle]
pub unsafe extern "C" fn rx_mysql_open(options: *const u8, length: usize) -> u64 {
    catch_unwind(|| {
        if options.is_null() || length == 0 || length > MAX_REQUEST {
            return 0;
        }
        let Ok(options) = serde_json::from_slice::<Options>(slice::from_raw_parts(options, length)) else {
            return 0;
        };
        database::register(&DATABASES, options, execute)
    }).unwrap_or(0)
}

#[no_mangle]
pub unsafe extern "C" fn rx_mysql_submit(db: u64, request: *const u8, length: usize) -> u64 {
    database::submit(&DATABASES, db, request, length)
}

#[no_mangle]
pub extern "C" fn rx_mysql_close(db: u64) {
    database::close(&DATABASES, db);
}

fn connect(options: &Options) -> Result<Conn> {
    let tls = options.tls.then(|| SslOpts::default().with_root_cert_path(options.ca.clone()));
    let timeout = Some(Duration::from_secs(5));
    let builder = OptsBuilder::new()
        .ip_or_hostname(Some(&options.host))
        .tcp_port(options.port)
        .user(Some(&options.user))
        .pass(Some(&options.password))
        .db_name(Some(&options.database))
        .ssl_opts(tls)
        .prefer_socket(false)
        .tcp_connect_timeout(timeout)
        .read_timeout(timeout)
        .write_timeout(timeout);
    Ok(Conn::new(builder)?)
}

fn execute(options: &Options, connection: &mut Option<Conn>, request: &[u8]) -> Result<Vec<u8>> {
    let request: Request = serde_json::from_slice(request)?;
    if request.statements.is_empty() || request.statements.len() > 128 ||
        (!request.transaction && request.statements.len() != 1) {
        return Err("Expected one statement or a transaction with 1 to 128 statements".into());
    }
    if connection.is_none() {
        *connection = Some(connect(options)?);
    }
    let result = run_request(connection.as_mut().unwrap(), request);
    if let Err(error) = &result {
        if error.downcast_ref::<mysql::Error>().is_some_and(mysql::Error::is_connectivity_error) {
            *connection = None;
        }
    }
    result
}

fn run_request(connection: &mut Conn, request: Request) -> Result<Vec<u8>> {
    if request.transaction {
        let mut transaction = connection.start_transaction(TxOpts::default())?;
        let response = run_queries(&mut transaction, request.statements)?;
        transaction.commit()?;
        Ok(response)
    } else {
        run_queries(connection, request.statements)
    }
}

fn run_queries(connection: &mut impl Queryable, queries: Vec<Query>) -> Result<Vec<u8>> {
    let mut results = Vec::with_capacity(queries.len());
    let mut remaining = MAX_RESULT;
    let mut rows_left = MAX_ROWS;
    for query in queries {
        let mut result = connection.exec_iter(query.sql, parameters(query.params)?)?;
        let columns = result.columns().as_ref().iter().map(|column| column.name_str().into_owned()).collect::<Vec<_>>();
        let binary = result.columns().as_ref().iter().map(|column| column.flags().contains(ColumnFlags::BINARY_FLAG)).collect::<Vec<_>>();
        let changes = result.affected_rows();
        let last_insert_id = result.last_insert_id().unwrap_or(0);
        let mut rows = Vec::new();
        while let Some(row) = result.next() {
            rows_left = rows_left.checked_sub(1).ok_or("MySQL result exceeds 50,000 rows")?;
            let row = row?.unwrap().into_iter().zip(&binary)
                .map(|(value, binary)| result_value(value, *binary)).collect::<Vec<_>>();
            remaining = remaining.checked_sub(serde_json::to_vec(&row)?.len() + 1).ok_or("MySQL result exceeds 8 MiB")?;
            rows.push(row);
        }
        results.push(json!({
            "columns": columns,
            "rows": rows,
            "changes": changes,
            "lastInsertId": unsigned(last_insert_id),
        }));
    }
    let response = serde_json::to_vec(&json!({ "results": results }))?;
    if response.len() > MAX_RESULT {
        return Err("MySQL result exceeds 8 MiB".into());
    }
    Ok(response)
}

fn parameters(value: Option<Value>) -> Result<Params> {
    Ok(match value {
        None => Params::Empty,
        Some(Value::Array(values)) => Params::Positional(values.into_iter().map(parameter).collect::<Result<Vec<_>>>()?),
        Some(Value::Object(values)) => Params::Named(values.into_iter().map(|(name, value)| -> Result<_> {
            Ok((name.trim_start_matches(':').as_bytes().to_vec(), parameter(value)?))
        }).collect::<Result<HashMap<_, _>>>()?),
        _ => return Err("MySQL parameters must be an array or a named object".into()),
    })
}

fn parameter(value: Value) -> Result<MySqlValue> {
    Ok(match value {
        Value::Null => MySqlValue::NULL,
        Value::Bool(value) => MySqlValue::Int(i64::from(value)),
        Value::Number(value) if value.is_i64() => MySqlValue::Int(value.as_i64().unwrap()),
        Value::Number(value) if value.is_f64() => MySqlValue::Double(value.as_f64().unwrap()),
        Value::String(value) => MySqlValue::Bytes(value.into_bytes()),
        Value::Object(value) if value.len() == 1 => {
            let hex = value.get("blob").and_then(Value::as_str).ok_or("Invalid MySQL BLOB")?;
            if hex.len() % 2 != 0 || !hex.bytes().all(|byte| byte.is_ascii_hexdigit()) {
                return Err("MySQL BLOB must contain pairs of hex digits".into());
            }
            let bytes = (0..hex.len()).step_by(2).map(|i| u8::from_str_radix(&hex[i..i + 2], 16))
                .collect::<std::result::Result<Vec<_>, _>>()?;
            MySqlValue::Bytes(bytes)
        }
        _ => return Err("Unsupported MySQL parameter type".into()),
    })
}

fn unsigned(value: u64) -> Value {
    if value > i64::MAX as u64 { json!(value.to_string()) } else { json!(value) }
}

fn result_value(value: MySqlValue, binary: bool) -> Value {
    match value {
        MySqlValue::NULL => Value::Null,
        MySqlValue::Int(value) => json!(value),
        MySqlValue::UInt(value) => unsigned(value),
        MySqlValue::Float(value) => json!(value),
        MySqlValue::Double(value) => json!(value),
        MySqlValue::Bytes(value) => {
            if !binary {
                if let Ok(text) = std::str::from_utf8(&value) {
                    return json!(text);
                }
            }
            let hex = value.iter().map(|byte| format!("{byte:02x}")).collect::<String>();
            json!({ "blob": hex })
        }
        MySqlValue::Date(y, m, d, h, minute, s, micros) => {
            let date = format!("{y:04}-{m:02}-{d:02} {h:02}:{minute:02}:{s:02}");
            if micros == 0 { json!(date) } else { json!(format!("{date}.{micros:06}")) }
        }
        MySqlValue::Time(negative, days, h, m, s, micros) => {
            let sign = if negative { "-" } else { "" };
            let hours = u64::from(days) * 24 + u64::from(h);
            let time = format!("{sign}{hours:02}:{m:02}:{s:02}");
            if micros == 0 { json!(time) } else { json!(format!("{time}.{micros:06}")) }
        }
    }
}
