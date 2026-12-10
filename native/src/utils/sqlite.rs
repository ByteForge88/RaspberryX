use std::io::Read;
use std::panic::catch_unwind;
use std::path::Path;
use std::slice;
use std::str;
use std::sync::OnceLock;
use std::time::Duration;

use rusqlite::backup::{Backup, StepResult};
use rusqlite::fallible_iterator::FallibleIterator;
use rusqlite::hooks::{AuthAction, AuthContext, Authorization};
use rusqlite::limits::Limit;
use rusqlite::types::{Value as SqlValue, ValueRef};
use rusqlite::{Batch, Connection, LoadExtensionGuard, OpenFlags, Statement};
use serde::{Deserialize, Serialize};
use serde_json::{json, Number, Value};

use super::database::{self, Result};

const MAX_PATH: usize = 32768;
const MAX_RESULT: usize = 8 * 1024 * 1024;
const MAX_STATEMENTS: usize = 128;
const MAX_ROWS: usize = 50_000;

#[derive(Deserialize)]
struct Request {
    #[serde(default)]
    transaction: bool,
    #[serde(default)]
    script: bool,
    #[serde(default)]
    statements: Vec<Query>,
    operation: Option<Operation>,
}

#[derive(Deserialize)]
#[serde(tag = "kind")]
enum Operation {
    Open,
    Backup { path: String, destination: String },
    Blob { database: String, table: String, column: String, rowid: i64 },
    Extension { path: String },
    Timeout { milliseconds: u32 },
    Extended { enabled: bool },
    Inspect { sql: String, params: Option<Value> },
}

#[derive(Deserialize)]
struct Query {
    sql: String,
    #[serde(default)]
    params: Option<Value>,
}

#[derive(Serialize)]
#[serde(rename_all = "camelCase")]
struct QueryResult {
    columns: Vec<String>,
    rows: Vec<Vec<Value>>,
    changes: u64,
    last_insert_id: i64,
}

#[derive(Clone)]
struct Options {
    path: String,
    flags: u32,
}

static DATABASES: database::Registry<Connection, Options> = OnceLock::new();

#[no_mangle]
pub unsafe extern "C" fn rx_sqlite_open(path: *const u8, length: usize) -> u64 {
    rx_sqlite_open_flags(path, length, 6)
}

#[no_mangle]
pub unsafe extern "C" fn rx_sqlite_open_flags(path: *const u8, length: usize, flags: u32) -> u64 {
    catch_unwind(|| {
        if path.is_null() || length == 0 || length > MAX_PATH || !matches!(flags, 1 | 2 | 6) {
            return 0;
        }
        let Ok(path) = str::from_utf8(slice::from_raw_parts(path, length)) else { return 0 };
        if path.contains('\0') || (path != ":memory:" && !Path::new(path).is_absolute()) {
            return 0;
        }
        database::register(&DATABASES, Options { path: path.into(), flags }, execute)
    }).unwrap_or(0)
}

#[no_mangle]
pub unsafe extern "C" fn rx_sqlite_submit(db: u64, request: *const u8, length: usize) -> u64 {
    database::submit(&DATABASES, db, request, length)
}

#[no_mangle]
pub extern "C" fn rx_sqlite_close(db: u64) {
    database::close(&DATABASES, db);
}

#[no_mangle]
pub extern "C" fn rx_sqlite_version() -> u32 {
    rusqlite::version_number() as u32
}

fn execute(options: &Options, connection: &mut Option<Connection>, request: &[u8]) -> Result<Vec<u8>> {
    if connection.is_none() {
        *connection = Some(open(options)?);
    }
    run_request(connection.as_mut().unwrap(), request)
}

fn open(options: &Options) -> Result<Connection> {
    let flags = OpenFlags::from_bits_retain(options.flags as i32) | OpenFlags::SQLITE_OPEN_NO_MUTEX;
    let connection = Connection::open_with_flags(&options.path, flags)?;
    connection.busy_timeout(Duration::from_secs(5))?;
    connection.set_limit(Limit::SQLITE_LIMIT_LENGTH, MAX_RESULT as i32)?;
    connection.pragma_update(None, "foreign_keys", true)?;
    Ok(connection)
}

fn run_request(connection: &mut Connection, request: &[u8]) -> Result<Vec<u8>> {
    let request: Request = serde_json::from_slice(request)?;
    if let Some(operation) = request.operation {
        let value = match operation {
            Operation::Open => Value::Bool(true),
            Operation::Backup { path, destination } => {
                let source = Connection::open_with_flags(path, OpenFlags::SQLITE_OPEN_READ_ONLY)?;
                source.busy_timeout(Duration::from_secs(5))?;
                let backup = Backup::new_with_names(&source, "main", connection, destination.as_str())?;
                if !matches!(backup.step(-1)?, StepResult::Done) {
                    return Err("SQLite backup could not complete because the database is busy".into());
                }
                Value::Bool(true)
            }
            Operation::Blob { database, table, column, rowid } => {
                let mut blob = connection.blob_open(database.as_str(), table.as_str(), column.as_str(), rowid, true)?;
                if blob.len() > MAX_RESULT / 2 {
                    return Err("SQLite BLOB exceeds 4 MiB".into());
                }
                let mut bytes = Vec::with_capacity(blob.len());
                blob.read_to_end(&mut bytes)?;
                row_value(ValueRef::Blob(&bytes))?
            }
            Operation::Extension { path } => {
                if !Path::new(&path).is_absolute() || path.contains('\0') {
                    return Err("A SQLite extension needs an absolute library path".into());
                }
                unsafe {
                    let _guard = LoadExtensionGuard::new(connection)?;
                    connection.load_extension(path, None::<&str>)?;
                }
                Value::Bool(true)
            }
            Operation::Timeout { milliseconds } => {
                connection.busy_timeout(Duration::from_millis(u64::from(milliseconds)))?;
                Value::Bool(true)
            }
            Operation::Extended { enabled } => {
                let code = unsafe { rusqlite::ffi::sqlite3_extended_result_codes(connection.handle(), i32::from(enabled)) };
                Value::Bool(code == rusqlite::ffi::SQLITE_OK)
            }
            Operation::Inspect { sql, params } => {
                let mut statement = prepare(connection, &sql)?;
                if params.is_some() {
                    bind(&mut statement, params)?;
                }
                json!({
                    "readOnly": statement.readonly(),
                    "explain": statement.is_explain(),
                    "paramCount": statement.parameter_count(),
                    "sql": statement.expanded_sql(),
                })
            }
        };
        return Ok(serde_json::to_vec(&json!({ "value": value }))?);
    }
    if request.statements.is_empty() || request.statements.len() > MAX_STATEMENTS ||
        (!request.transaction && request.statements.len() != 1) {
        return Err("Expected one statement or a transaction with 1 to 128 statements".into());
    }

    if request.script {
        let sql = &request.statements[0].sql;
        if request.transaction || sql.contains('\0') || request.statements[0].params.is_some() {
            return Err("Invalid SQLite script request".into());
        }

        let before = connection.total_changes();
        connection.authorizer(Some(authorize));
        let execution = connection.execute_batch(sql);
        connection.authorizer(None::<fn(AuthContext<'_>) -> Authorization>);
        execution?;
        return Ok(serde_json::to_vec(&Response { results: vec![QueryResult {
            columns: Vec::new(),
            rows: Vec::new(),
            changes: connection.total_changes() - before,
            last_insert_id: connection.last_insert_rowid(),
        }] })?);
    }

    if request.transaction {
        let transaction = connection.transaction()?;
        let response = run_queries(&transaction, request.statements)?;
        transaction.commit()?;
        Ok(response)
    } else {
        run_queries(connection, request.statements)
    }
}

fn authorize(context: AuthContext<'_>) -> Authorization {
    match context.action {
        AuthAction::Transaction { .. } | AuthAction::Savepoint { .. } => Authorization::Deny,
        _ => Authorization::Allow,
    }
}

fn run_queries(connection: &Connection, queries: Vec<Query>) -> Result<Vec<u8>> {
    let mut remaining = MAX_RESULT;
    let mut rows_left = MAX_ROWS;
    let mut results = Vec::with_capacity(queries.len());
    for query in queries {
        let result = run_query(connection, query, &mut remaining, &mut rows_left)?;
        results.push(result);
    }

    let response = serde_json::to_vec(&Response { results })?;
    if response.len() > MAX_RESULT {
        return Err("SQLite result exceeds 8 MiB".into());
    }
    Ok(response)
}

#[derive(Serialize)]
struct Response {
    results: Vec<QueryResult>,
}

fn prepare<'a>(connection: &'a Connection, sql: &str) -> Result<Statement<'a>> {
    if sql.contains('\0') {
        return Err("SQL contains a NUL byte".into());
    }

    // Reject explicit transaction control while preparing plugin SQL. The worker owns the
    // transaction and must be able to roll it back if a later statement fails.
    connection.authorizer(Some(authorize));
    let prepared = (|| -> Result<Statement<'_>> {
        let mut batch = Batch::new(connection, sql);
        let statement = batch.next()?.ok_or("SQL is empty")?;
        if batch.next()?.is_some() {
            return Err("Use transaction() for multiple SQL statements".into());
        }
        Ok(statement)
    })();
    connection.authorizer(None::<fn(AuthContext<'_>) -> Authorization>);

    prepared
}


fn run_query(connection: &Connection, query: Query, remaining: &mut usize, rows_left: &mut usize) -> Result<QueryResult> {
    let mut statement = prepare(connection, &query.sql)?;
    bind(&mut statement, query.params)?;
    let columns: Vec<String> = statement.column_names().into_iter().map(str::to_owned).collect();
    *remaining = remaining.checked_sub(serde_json::to_vec(&columns)?.len()).ok_or("SQLite result exceeds 8 MiB")?;
    let changes_before = connection.total_changes();
    let mut rows = statement.raw_query();
    let mut result = Vec::new();
    while let Some(row) = rows.next()? {
        *rows_left = rows_left.checked_sub(1).ok_or("SQLite result exceeds 50,000 rows")?;
        let mut values = Vec::with_capacity(columns.len());
        for index in 0..columns.len() {
            let value = row_value(row.get_ref(index)?)?;
            let bytes = serde_json::to_vec(&value)?.len() + 1;
            *remaining = remaining.checked_sub(bytes).ok_or("SQLite result exceeds 8 MiB")?;
            values.push(value);
        }
        *remaining = remaining.checked_sub(2).ok_or("SQLite result exceeds 8 MiB")?;
        result.push(values);
    }

    Ok(QueryResult {
        columns,
        rows: result,
        changes: connection.total_changes() - changes_before,
        last_insert_id: connection.last_insert_rowid(),
    })
}

fn bind(statement: &mut Statement<'_>, params: Option<Value>) -> Result<()> {
    let count = statement.parameter_count();
    match params {
        None if count == 0 => {}
        Some(Value::Array(values)) if values.len() == count => {
            for (index, value) in values.into_iter().enumerate() {
                statement.raw_bind_parameter(index + 1, sql_value(value)?)?;
            }
        }
        Some(Value::Object(values)) if values.len() == count => {
            for (name, value) in values {
                let index = statement.parameter_index(&name)?
                    .ok_or_else(|| format!("Unknown SQLite parameter {name}"))?;
                statement.raw_bind_parameter(index, sql_value(value)?)?;
            }
        }
        _ => return Err("SQLite parameter count does not match the statement".into()),
    }
    Ok(())
}

fn sql_value(value: Value) -> Result<SqlValue> {
    Ok(match value {
        Value::Null => SqlValue::Null,
        Value::Bool(value) => SqlValue::Integer(i64::from(value)),
        Value::Number(value) if value.is_i64() => SqlValue::Integer(value.as_i64().unwrap()),
        Value::Number(value) if value.is_f64() => SqlValue::Real(value.as_f64().unwrap()),
        Value::String(value) => SqlValue::Text(value),
        Value::Object(value) if value.len() == 1 => {
            let hex = value.get("blob").and_then(Value::as_str).ok_or("Expected a SQLite BLOB")?;
            if hex.len() % 2 != 0 || !hex.bytes().all(|byte| byte.is_ascii_hexdigit()) {
                return Err("SQLite BLOB must contain pairs of hex digits".into());
            }
            let bytes = hex.as_bytes().chunks_exact(2).map(|pair| -> Result<u8> {
                Ok(u8::from_str_radix(str::from_utf8(pair)?, 16)?)
            }).collect::<Result<Vec<_>>>()?;
            SqlValue::Blob(bytes)
        }
        _ => return Err("Unsupported SQLite parameter type".into()),
    })
}

fn row_value(value: ValueRef<'_>) -> Result<Value> {
    Ok(match value {
        ValueRef::Null => Value::Null,
        ValueRef::Integer(value) => Value::from(value),
        ValueRef::Real(value) => Value::Number(Number::from_f64(value).ok_or("SQLite REAL is not finite")?),
        ValueRef::Text(value) => Value::from(str::from_utf8(value)?),
        ValueRef::Blob(value) => {
            const HEX: &[u8; 16] = b"0123456789abcdef";
            let mut hex = String::with_capacity(value.len() * 2);
            for &byte in value {
                hex.push(HEX[(byte >> 4) as usize] as char);
                hex.push(HEX[(byte & 15) as usize] as char);
            }
            json!({ "blob": hex })
        }
    })
}
