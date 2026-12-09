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

use function array_combine;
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

    private int $changes = 0;
    private int $lastInsertRowID = 0;

    private int $handle = 0;

    /**
     * Opens a file on first use. Pass an absolute path or ":memory:".
     */
    public function __construct(string $path){
        if($path !== ":memory:"){
            if(!Path::isAbsolute($path) || str_contains($path, "\0")){
                throw new InvalidArgumentException("SQLite needs an absolute database path or :memory:");
            }

            $path = Path::canonicalize($path);
        }

        $this->handle = Native::get()->rx_sqlite_open($path, strlen($path));

        if($this->handle === 0){
            throw new RuntimeException("Could not create a SQLite connection");
        }
    }

    /**
     * Runs one statement. Use positional or named parameters, including the name's prefix.
     * To bind a BLOB, pass ["blob" => bin2hex($bytes)] as the value.
     *
     * @param array<int|string, null|bool|int|float|string|array{blob: string}> $params
     * @return PromiseInterface<array{columns: list<string>, rows: list<array>, changes: int, lastInsertId: int}>
     */
    public function query(string $sql, array $params = []) : PromiseInterface{
        return $this->submit([["sql" => $sql, "params" => $params]], false)
            ->then(static fn(array $results) : array => $results[0]);
    }

    /**
     * Runs a SQL script. Use prepare() to bind values.
     *
     * @return PromiseInterface<bool>
     */
    public function exec(string $sql) : PromiseInterface{
        return $this->submit([["sql" => $sql]], false, true)
            ->then(static fn(array $results) : bool => true);
    }

    public function prepare(string $sql) : SQL{
        return new SQL($this)->prepare($sql);
    }

    /**
     * Returns the first column, or the whole first row keyed by column name.
     *
     * @return PromiseInterface<mixed>
     */
    public function querySingle(string $sql, bool $entireRow = false) : PromiseInterface{
        return $this->query($sql)->then(static function(array $result) use($entireRow) : mixed{
            $row = $result["rows"][0] ?? null;

            return $entireRow ? ($row === null ? [] : array_combine($result["columns"], $row)) : ($row[0] ?? null);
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
    public function close() : void{
        if($this->handle !== 0){
            Native::get()->rx_sqlite_close($this->handle);
            $this->handle = 0;
        }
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
        if($this->handle === 0){
            return reject(new RuntimeException("The SQLite connection is closed"));
        }

        try{
            $request = json_encode(["transaction" => $transaction, "statements" => $statements, "script" => $script], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        }catch(JsonException $exception){
            return reject($exception);
        }

        $job = Native::get()->rx_sqlite_submit($this->handle, $request, strlen($request));

        if($job === 0){
            return reject(new RuntimeException("Could not queue the SQLite request"));
        }

        $deferred = new Deferred();
        $expected = count($statements);
        Native::await($job, function(string $response) use($deferred, $expected) : void{
            try{
                $reply = json_decode($response, true, 32, JSON_THROW_ON_ERROR);

                if(isset($reply["error"])){
                    throw new RuntimeException($reply["error"]);
                }

                if(!isset($reply["results"]) || count($reply["results"]) !== $expected){
                    throw new RuntimeException("The SQLite worker returned an invalid result");
                }

                $results = $reply["results"];
                $last = $results[$expected - 1];
                $this->changes = $last["changes"];
                $this->lastInsertRowID = $last["lastInsertId"];
            }catch(Throwable $exception){
                $deferred->reject($exception);
                return;
            }

            $deferred->resolve($results);
        });

        return $deferred->promise();
    }
}
