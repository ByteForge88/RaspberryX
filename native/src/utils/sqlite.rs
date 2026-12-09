use std::collections::{HashMap, VecDeque};
use std::error::Error;
use std::panic::{catch_unwind, AssertUnwindSafe};
use std::path::Path;
use std::slice;
use std::str;
use std::sync::atomic::{AtomicU64, Ordering};
use std::sync::{Arc, Mutex, MutexGuard, OnceLock};
use std::time::Duration;

use rusqlite::fallible_iterator::FallibleIterator;
use rusqlite::hooks::{AuthAction, AuthContext, Authorization};
use rusqlite::limits::Limit;
use rusqlite::types::{Value as SqlValue, ValueRef};
use rusqlite::{Batch, Connection, Statement};
use serde::{Deserialize, Serialize};
use serde_json::{json, Number, Value};

use crate::{completions, pool};

const MAX_PATH: usize = 32768;
const MAX_REQUEST: usize = 1024 * 1024;
const MAX_RESULT: usize = 8 * 1024 * 1024;
const MAX_STATEMENTS: usize = 128;
const MAX_QUEUE: usize = 64;
const MAX_ROWS: usize = 50_000;

type Result<T> = std::result::Result<T, Box<dyn Error>>;
type Connections = HashMap<u64, Arc<Database>>;

static NEXT_DB: AtomicU64 = AtomicU64::new(1);
static DATABASES: OnceLock<Mutex<Connections>> = OnceLock::new();

struct Database {
    path: String,
    state: Mutex<State>,
}

#[derive(Default)]
struct State {
    waiting: VecDeque<Job>,
    connection: Option<Connection>,
    running: bool,
    closed: bool,
}

struct Job {
    id: u64,
    request: Vec<u8>,
}

#[derive(Deserialize)]
struct Request {
    transaction: bool,
    #[serde(default)]
    script: bool,
    statements: Vec<Query>,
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

fn lock<T>(mutex: &Mutex<T>) -> MutexGuard<'_, T> {
    mutex.lock().unwrap_or_else(|poisoned| poisoned.into_inner())
}

fn databases() -> MutexGuard<'static, Connections> {
    lock(DATABASES.get_or_init(|| Mutex::new(HashMap::new())))
}

#[no_mangle]
pub unsafe extern "C" fn rx_sqlite_open(path: *const u8, path_len: usize) -> u64 {
    catch_unwind(|| {
        if path.is_null() || path_len == 0 || path_len > MAX_PATH {
            return 0;
        }
        let Ok(path) = str::from_utf8(slice::from_raw_parts(path, path_len)) else {
            return 0;
        };
        if path.contains('\0') || (path != ":memory:" && !Path::new(path).is_absolute()) {
            return 0;
        }

        let id = NEXT_DB.fetch_add(1, Ordering::Relaxed);
        databases().insert(id, Arc::new(Database {
            path: path.to_owned(),
            state: Mutex::new(State::default()),
        }));
        id
    }).unwrap_or(0)
}

#[no_mangle]
pub unsafe extern "C" fn rx_sqlite_submit(db: u64, request: *const u8, request_len: usize) -> u64 {
    catch_unwind(|| {
        if request.is_null() || request_len == 0 || request_len > MAX_REQUEST {
            return 0;
        }
        let database = databases().get(&db).cloned();
        let Some(database) = database else { return 0 };
        let request = slice::from_raw_parts(request, request_len).to_vec();
        let mut state = lock(&database.state);
        if state.closed || state.waiting.len() >= MAX_QUEUE {
            return 0;
        }

        let id = completions::next_id();
        state.waiting.push_back(Job { id, request });
        let start = !state.running;
        state.running = true;
        drop(state);
        if start {
            pool::spawn_sqlite(move || run_next(database));
        }
        id
    }).unwrap_or(0)
}

#[no_mangle]
pub extern "C" fn rx_sqlite_close(db: u64) {
    let _ = catch_unwind(|| {
        let database = databases().remove(&db);
        if let Some(database) = database {
            let mut state = lock(&database.state);
            state.closed = true;
            let start = !state.running;
            drop(state);
            if start {
                pool::spawn_sqlite(move || run_next(database));
            }
        }
    });
}

fn run_next(database: Arc<Database>) {
    // Never hold the queue lock while SQLite opens, runs SQL, or closes a file.
    let (job, mut connection) = {
        let mut state = lock(&database.state);
        (state.waiting.pop_front(), state.connection.take())
    };

    if let Some(job) = job {
        let response = match catch_unwind(AssertUnwindSafe(|| {
            if connection.is_none() {
                connection = Some(open(&database.path)?);
            }
            run_request(connection.as_mut().unwrap(), &job.request)
        })) {
            Ok(Ok(response)) => response,
            Ok(Err(error)) => error_reply(&error.to_string()),
            Err(_) => {
                connection = None;
                error_reply("The SQLite worker panicked")
            }
        };
        completions::complete(job.id, response);
    }

    let mut state = lock(&database.state);
    let more = !state.waiting.is_empty();
    if more || !state.closed {
        state.connection = connection;
    }
    state.running = more;
    drop(state);
    if more {
        pool::spawn_sqlite(move || run_next(database));
    }
}

fn open(path: &str) -> Result<Connection> {
    let connection = if path == ":memory:" {
        Connection::open_in_memory()?
    } else {
        Connection::open(path)?
    };
    connection.busy_timeout(Duration::from_secs(5))?;
    connection.set_limit(Limit::SQLITE_LIMIT_LENGTH, MAX_RESULT as i32)?;
    connection.pragma_update(None, "foreign_keys", true)?;
    Ok(connection)
}

fn error_reply(message: &str) -> Vec<u8> {
    json!({ "error": message }).to_string().into_bytes()
}

fn run_request(connection: &mut Connection, request: &[u8]) -> Result<Vec<u8>> {
    let request: Request = serde_json::from_slice(request)?;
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
    for (index, query) in queries.into_iter().enumerate() {
        let result = run_query(connection, query, &mut remaining, &mut rows_left)
            .map_err(|error| format!("SQLite statement {}: {error}", index + 1))?;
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

fn run_query(connection: &Connection, query: Query, remaining: &mut usize, rows_left: &mut usize) -> Result<QueryResult> {
    if query.sql.contains('\0') {
        return Err("SQL contains a NUL byte".into());
    }

    // Reject explicit transaction control while preparing plugin SQL. The worker owns the
    // transaction and must be able to roll it back if a later statement fails.
    connection.authorizer(Some(authorize));
    let prepared = (|| -> Result<Statement<'_>> {
        let mut batch = Batch::new(connection, &query.sql);
        let statement = batch.next()?.ok_or("SQL is empty")?;
        if batch.next()?.is_some() {
            return Err("Use transaction() for multiple SQL statements".into());
        }
        Ok(statement)
    })();
    connection.authorizer(None::<fn(AuthContext<'_>) -> Authorization>);

    let mut statement = prepared?;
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
