<?php

declare(strict_types=1);

namespace raspberry\utils;

use raspberry\native\Native;

use InvalidArgumentException;
use JsonException;
use RuntimeException;
use Throwable;

use React\Promise\Deferred;
use React\Promise\PromiseInterface;

use Symfony\Component\Filesystem\Path;

use function base64_encode;
use function fopen;
use function getcwd;
use function hex2bin;
use function intdiv;
use function count;
use function json_decode;
use function json_encode;
use function str_contains;
use function str_replace;
use function strlen;

use function React\Promise\reject;

use const JSON_PRESERVE_ZERO_FRACTION;
use const JSON_THROW_ON_ERROR;

/**
 * A SQLite connection that runs statements on Rust workers. Promises settle on the server thread.
 */
class SQLite3{

    public const int INTEGER = 1;
    public const int FLOAT = 2;
    public const int TEXT = 3;
    public const int BLOB = 4;
    public const int NULL = 5;

    public const int ASSOC = 1;
    public const int NUM = 2;
    public const int BOTH = 3;
    public const int OPEN_READONLY = 1;
    public const int OPEN_READWRITE = 2;
    public const int OPEN_CREATE = 4;
    public const int DETERMINISTIC = 2048;
    public const int OK = 0;
    public const int DENY = 1;
    public const int IGNORE = 2;
    public const int CREATE_INDEX = 1;
    public const int CREATE_TABLE = 2;
    public const int CREATE_TEMP_INDEX = 3;
    public const int CREATE_TEMP_TABLE = 4;
    public const int CREATE_TEMP_TRIGGER = 5;
    public const int CREATE_TEMP_VIEW = 6;
    public const int CREATE_TRIGGER = 7;
    public const int CREATE_VIEW = 8;
    public const int DELETE = 9;
    public const int DROP_INDEX = 10;
    public const int DROP_TABLE = 11;
    public const int DROP_TEMP_INDEX = 12;
    public const int DROP_TEMP_TABLE = 13;
    public const int DROP_TEMP_TRIGGER = 14;
    public const int DROP_TEMP_VIEW = 15;
    public const int DROP_TRIGGER = 16;
    public const int DROP_VIEW = 17;
    public const int INSERT = 18;
    public const int PRAGMA = 19;
    public const int READ = 20;
    public const int SELECT = 21;
    public const int TRANSACTION = 22;
    public const int UPDATE = 23;
    public const int ATTACH = 24;
    public const int DETACH = 25;
    public const int ALTER_TABLE = 26;
    public const int REINDEX = 27;
    public const int ANALYZE = 28;
    public const int CREATE_VTABLE = 29;
    public const int DROP_VTABLE = 30;
    public const int FUNCTION = 31;
    public const int SAVEPOINT = 32;
    public const int COPY = 0;
    public const int RECURSIVE = 33;

    private int $lastErrorCode = 0;
    private string $lastErrorMsg = "not an error";
    private bool $exceptions = true;
    private bool $extendedResultCodes = false;

    private int $changes = 0;
    private int $lastInsertRowID = 0;

    private int $handle = 0;
    private string $filename = "";

    /**
     * Opens a file on first use. Pass a file path or ":memory:".
     */
    public function __construct(string $filename, int $flags = self::OPEN_READWRITE | self::OPEN_CREATE, string $encryptionKey = ""){
        $this->register($filename, $flags, $encryptionKey);
    }

    /**
     * Opens a connection and reports the result asynchronously.
     *
     * @return PromiseInterface<bool>
     */
    public function open(string $filename, int $flags = self::OPEN_READWRITE | self::OPEN_CREATE, string $encryptionKey = "") : PromiseInterface{
        $this->register($filename, $flags, $encryptionKey);
        return $this->operate(["kind" => "Open"]);
    }

    private function register(string $filename, int $flags, string $encryptionKey) : void{
        if($this->handle !== 0){
            throw new RuntimeException("The SQLite connection is already open");
        }

        if($encryptionKey !== ""){
            throw new InvalidArgumentException("This SQLite build has no encryption codec");
        }

        if($filename === "" || str_contains($filename, "\0")){
            throw new InvalidArgumentException("Invalid SQLite database path");
        }

        if($filename !== ":memory:"){
            $filename = Path::makeAbsolute($filename, getcwd() ?: throw new RuntimeException("Cannot determine the current directory"));
        }

        $this->handle = Native::get()->rx_sqlite_open_flags($filename, strlen($filename), $flags);
        if($this->handle === 0){
            throw new RuntimeException("Could not register the SQLite connection");
        }

        $this->filename = $filename;
        $this->extendedResultCodes = false;
        $this->lastErrorCode = 0;
        $this->lastErrorMsg = "not an error";
        $this->lastInsertRowID = 0;
        $this->changes = 0;
    }

    /**
     * Copies a file-backed main database into the destination connection.
     *
     * @return PromiseInterface<bool>
     */
    public function backup(SQLite3 $destination, string $sourceDatabase = "main", string $destinationDatabase = "main") : PromiseInterface{
        if($this->filename === ":memory:" || $this->filename === $destination->filename || $sourceDatabase !== "main"){
            return reject(new InvalidArgumentException("Backup needs a file-backed main source and a separate destination"));
        }

        $path = $this->filename;
        return $this->operate(["kind" => "Open"])->then(static function(bool $opened) use($destination, $destinationDatabase, $path) : bool|PromiseInterface{
            return $opened ? $destination->operate(["kind" => "Backup", "path" => $path, "destination" => $destinationDatabase]) : false;
        });
    }

    /**
     * Returns a read-only memory stream containing a snapshot of the BLOB.
     *
     * @return PromiseInterface<resource|false>
     */
    public function openBlob(string $table, string $column, int $rowid, string $database = "main", int $flags = self::OPEN_READONLY) : PromiseInterface{
        if($flags !== self::OPEN_READONLY){
            return reject(new InvalidArgumentException("SQLite BLOB streams are read-only"));
        }

        return $this->operate(["kind" => "Blob", "database" => $database, "table" => $table, "column" => $column, "rowid" => $rowid])
            ->then(static fn(array|false $blob) => $blob === false ? false : fopen("data://application/octet-stream;base64," . base64_encode(hex2bin($blob["blob"])), "rb"));
    }

    /**
     * Loads a native extension from an explicit absolute path.
     *
     * @return PromiseInterface<bool>
     */
    public function loadExtension(string $name) : PromiseInterface{
        if(!Path::isAbsolute($name) || str_contains($name, "\0")){
            return reject(new InvalidArgumentException("A SQLite extension needs an absolute library path"));
        }

        return $this->operate(["kind" => "Extension", "path" => Path::canonicalize($name)]);
    }

    /** @return PromiseInterface<bool> */
    public function busyTimeout(int $milliseconds) : PromiseInterface{
        if($milliseconds < 0 || $milliseconds > 0x7fffffff){
            throw new InvalidArgumentException("Invalid SQLite busy timeout");
        }

        return $this->operate(["kind" => "Timeout", "milliseconds" => $milliseconds]);
    }

    public function enableExceptions(bool $enable = false) : bool{
        $previous = $this->exceptions;
        $this->exceptions = $enable;
        return $previous;
    }

    /** @return PromiseInterface<bool> */
    public function enableExtendedResultCodes(bool $enable = true) : PromiseInterface{
        $handle = $this->handle;
        return $this->operate(["kind" => "Extended", "enabled" => $enable])->then(function(bool $ok) use($enable, $handle) : bool{
            if($ok && $this->handle === $handle){
                $this->extendedResultCodes = $enable;
            }

            return $ok;
        });
    }

    public function lastErrorCode() : int{
        return $this->extendedResultCodes ? $this->lastErrorCode : $this->lastErrorCode & 0xff;
    }

    public function lastExtendedErrorCode() : int{
        return $this->lastErrorCode;
    }

    public function lastErrorMsg() : string{
        return $this->lastErrorMsg;
    }

    /** @return array{versionString: string, versionNumber: int} */
    public static function version() : array{
        $version = Native::get()->rx_sqlite_version();
        return [
            "versionString" => intdiv($version, 1000000) . "." . (intdiv($version, 1000) % 1000) . "." . ($version % 1000),
            "versionNumber" => $version
        ];
    }

    /**
     * @internal
     */
    public function inspect(string $sql, ?array $params) : PromiseInterface{
        return $this->operate(["kind" => "Inspect", "sql" => $sql, "params" => $params]);
    }

    /**
     * Runs one statement. Use positional or named parameters, including the name's prefix.
     * To bind a BLOB, pass ["blob" => bin2hex($bytes)] as the value.
     *
     * @param array<int|string, null|bool|int|float|string|array{blob: string}> $params
     * @return PromiseInterface<SQLite3Result|false>
     */
    public function query(string $sql, array $params = []) : PromiseInterface{
        return $this->submit([["sql" => $sql, "params" => $params]], false)
            ->then(static fn(array|false $results) : SQLite3Result|false => $results === false ? false : new SQLite3Result($results[0]));
    }

    /**
     * Runs a SQL script. Use prepare() to bind values.
     *
     * @return PromiseInterface<bool>
     */
    public function exec(string $sql) : PromiseInterface{
        return $this->submit([["sql" => $sql]], false, true)
            ->then(static fn(array|false $results) : bool => $results !== false);
    }

    public function prepare(string $sql) : SQLite3Stmt{
        return new SQLite3Stmt($this)->prepare($sql);
    }

    /**
     * Returns the first column, or the whole first row keyed by column name.
     *
     * @return PromiseInterface<mixed>
     */
    public function querySingle(string $sql, bool $entireRow = false) : PromiseInterface{
        return $this->query($sql)->then(static function(SQLite3Result|false $result) use($entireRow) : mixed{
            if($result === false){
                return false;
            }

            $row = $result->fetchArray($entireRow ? self::ASSOC : self::NUM);
            return $entireRow ? ($row === false ? [] : $row) : ($row[0] ?? null);
        });
    }

    /**
     * Number of affected rows reported by the last successful operation delivered to PHP.
     */
    public function changes() : int{
        return $this->changes;
    }

    public function lastInsertRowID() : int{
        return $this->lastInsertRowID;
    }

    public static function escapeString(string $value) : string{
        return str_replace("'", "''", $value);
    }

    /**
     * Runs the statements in one transaction and rolls back if any statement fails.
     *
     * @param list<array{sql: string, params?: array<int|string, null|bool|int|float|string|array{blob: string}>}> $statements
     * @return PromiseInterface<list<array>>
     */
    public function transaction(array $statements) : PromiseInterface{
        return $this->submit($statements, true);
    }

    /**
     * Closes the connection after its queued work finishes. New submissions fail immediately.
     */
    public function close() : bool{
        if($this->handle !== 0){
            Native::get()->rx_sqlite_close($this->handle);
            $this->handle = 0;
        }

        return true;
    }

    public function __destruct(){
        $this->close();
    }

    private function __clone(){
    }

    public function __serialize() : array{
        throw new RuntimeException("A SQLite connection cannot be serialized");
    }

    public function __unserialize(array $data) : void{
        throw new RuntimeException("A SQLite connection cannot be restored from serialized data");
    }

    /**
     * @param list<array{sql: string, params?: array<int|string, null|bool|int|float|string|array{blob: string}>}> $statements
     * @return PromiseInterface<list<array>>
     */
    private function submit(array $statements, bool $transaction, bool $script = false) : PromiseInterface{
        return $this->request(["transaction" => $transaction, "statements" => $statements, "script" => $script], count($statements));
    }

    private function operate(array $operation) : PromiseInterface{
        return $this->request(["operation" => $operation], null);
    }

    private function request(array $payload, ?int $expected) : PromiseInterface{
        if($this->handle === 0){
            return reject(new RuntimeException("The SQLite connection is closed"));
        }

        try{
            $request = json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        }catch(JsonException $exception){
            return reject($exception);
        }

        $job = Native::get()->rx_sqlite_submit($this->handle, $request, strlen($request));

        if($job === 0){
            return reject(new RuntimeException("Could not queue the SQLite request"));
        }

        $deferred = new Deferred();
        $handle = $this->handle;
        Native::await($job, function(string $response) use($deferred, $expected, $handle) : void{
            try{
                $reply = json_decode($response, true, 32, JSON_THROW_ON_ERROR);

                if(isset($reply["error"])){
                    $code = $reply["code"] ?? 1;
                    if($handle === $this->handle){
                        $this->lastErrorCode = $code;
                        $this->lastErrorMsg = $reply["error"];
                    }

                    if(!$this->exceptions){
                        $deferred->resolve(false);
                        return;
                    }

                    throw new RuntimeException($reply["error"], $code);
                }

                if($handle === $this->handle){
                    $this->lastErrorCode = 0;
                    $this->lastErrorMsg = "not an error";
                }

                if($expected === null){
                    $deferred->resolve($reply["value"]);
                    return;
                }

                if(!isset($reply["results"]) || count($reply["results"]) !== $expected){
                    throw new RuntimeException("The SQLite worker returned an invalid result");
                }

                $results = $reply["results"];
                $last = $results[$expected - 1];
                if($handle === $this->handle){
                    $this->changes = $last["changes"];
                    $this->lastInsertRowID = $last["lastInsertId"];
                }
            }catch(Throwable $exception){
                $deferred->reject($exception);
                return;
            }

            $deferred->resolve($results);
        });

        return $deferred->promise();
    }
}
