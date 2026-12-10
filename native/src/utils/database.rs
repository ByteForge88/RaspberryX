use std::collections::{HashMap, VecDeque};
use std::error::Error;
use std::panic::{catch_unwind, AssertUnwindSafe};
use std::slice;
use std::sync::atomic::{AtomicU64, Ordering};
use std::sync::{Arc, Mutex, MutexGuard, OnceLock};

use crate::{completions, pool};

pub(super) type Result<T> = std::result::Result<T, Box<dyn Error>>;
const MAX_REQUEST: usize = 1024 * 1024;
const MAX_QUEUE: usize = 64;

static NEXT_DB: AtomicU64 = AtomicU64::new(1);
pub(super) type Registry<C, O> = OnceLock<Mutex<HashMap<u64, Arc<Database<C, O>>>>>;

pub(super) struct Database<C, O> {
    options: O,
    state: Mutex<State<C>>,
    execute: fn(&O, &mut Option<C>, &[u8]) -> Result<Vec<u8>>,
}

struct State<C> {
    waiting: VecDeque<Job>,
    connection: Option<C>,
    running: bool,
    closed: bool,
}

struct Job {
    id: u64,
    request: Vec<u8>,
}

fn lock<T>(mutex: &Mutex<T>) -> MutexGuard<'_, T> {
    mutex.lock().unwrap_or_else(|poisoned| poisoned.into_inner())
}

pub(super) fn register<C, O>(
    registry: &Registry<C, O>, options: O,
    execute: fn(&O, &mut Option<C>, &[u8]) -> Result<Vec<u8>>,
) -> u64 {
    let id = NEXT_DB.fetch_add(1, Ordering::Relaxed);
    lock(registry.get_or_init(|| Mutex::new(HashMap::new()))).insert(id, Arc::new(Database {
        options,
        state: Mutex::new(State { waiting: VecDeque::new(), connection: None, running: false, closed: false }),
        execute,
    }));
    id
}

pub(super) unsafe fn submit<C: Send + 'static, O: Send + Sync + 'static>(
    registry: &Registry<C, O>, db: u64, request: *const u8, request_len: usize,
) -> u64 {
    catch_unwind(|| {
        if request.is_null() || request_len == 0 || request_len > MAX_REQUEST {
            return 0;
        }
        let database = registry.get().and_then(|registry| lock(registry).get(&db).cloned());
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
            pool::spawn_database(move || run_next(database));
        }
        id
    }).unwrap_or(0)
}

pub(super) fn close<C: Send + 'static, O: Send + Sync + 'static>(registry: &Registry<C, O>, db: u64) {
    let _ = catch_unwind(|| {
        let database = registry.get().and_then(|registry| lock(registry).remove(&db));
        if let Some(database) = database {
            let mut state = lock(&database.state);
            state.closed = true;
            let start = !state.running;
            drop(state);
            if start {
                pool::spawn_database(move || run_next(database));
            }
        }
    });
}

fn run_next<C: Send + 'static, O: Send + Sync + 'static>(database: Arc<Database<C, O>>) {
    // Never hold the queue lock while a database opens, runs SQL, or closes.
    let (job, mut connection) = {
        let mut state = lock(&database.state);
        (state.waiting.pop_front(), state.connection.take())
    };

    if let Some(job) = job {
        let response = match catch_unwind(AssertUnwindSafe(|| {
            (database.execute)(&database.options, &mut connection, &job.request)
        })) {
            Ok(Ok(response)) => response,
            Ok(Err(error)) => error_reply(error.as_ref()),
            Err(_) => {
                connection = None;
                serde_json::json!({ "error": "The database worker panicked" }).to_string().into_bytes()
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
        pool::spawn_database(move || run_next(database));
    }
}

fn error_reply(error: &(dyn Error + 'static)) -> Vec<u8> {
    let mut code = 1;
    if let Some(rusqlite::Error::SqliteFailure(error, _)) = error.downcast_ref::<rusqlite::Error>() {
        code = error.extended_code;
    } else if let Some(mysql::Error::MySqlError(error)) = error.downcast_ref::<mysql::Error>() {
        code = i32::from(error.code);
    }
    serde_json::json!({ "error": error.to_string(), "code": code }).to_string().into_bytes()
}
