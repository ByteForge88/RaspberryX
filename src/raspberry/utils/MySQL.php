<?php

declare(strict_types=1);

namespace raspberry\utils;

use raspberry\native\Native;

use InvalidArgumentException;
use JsonException;
use RuntimeException;
use SensitiveParameter;
use Throwable;

use React\Promise\Deferred;
use React\Promise\PromiseInterface;

use function count;
use function json_decode;
use function json_encode;
use function strlen;

use function React\Promise\reject;

use const JSON_PRESERVE_ZERO_FRACTION;
use const JSON_THROW_ON_ERROR;

class MySQL{

    private int $handle = 0;

    /**
     * Opens a connection on first use. TLS verifies the server against public roots or a CA file.
     */
    public function __construct(string $host, string $user, #[SensitiveParameter] string $password, string $database, int $port = 3306, bool $tls = true, ?string $ca = null){
        if($host === "" || $port < 1 || $port > 65535 || (!$tls && $ca !== null)){
            throw new InvalidArgumentException("Invalid MySQL host, port or TLS options");
        }

        $options = json_encode(["host" => $host, "user" => $user, "password" => $password, "database" => $database, "port" => $port, "tls" => $tls, "ca" => $ca], JSON_THROW_ON_ERROR);
        $this->handle = Native::get()->rx_mysql_open($options, strlen($options));

        if($this->handle === 0){
            throw new RuntimeException("Could not register the MySQL connection");
        }
    }

    public function prepare(string $sql) : SQL{
        return new SQL($this)->prepare($sql);
    }

    public function query(string $sql, array $params = []) : PromiseInterface{
        return $this->submit([["sql" => $sql, "params" => $params]], false)
            ->then(static fn(array $results) : array => $results[0]);
    }

    public function exec(string $sql) : PromiseInterface{
        return $this->query($sql)->then(static fn(array $result) : bool => true);
    }

    /**
     * Runs the given statements in one transaction on the server.
     *
     * @param list<array{sql: string, params?: array}> $statements
     */
    public function transaction(array $statements) : PromiseInterface{
        return $this->submit($statements, true);
    }

    public function close() : void{
        if($this->handle !== 0){
            Native::get()->rx_mysql_close($this->handle);
            $this->handle = 0;
        }
    }

    public function __destruct(){
        $this->close();
    }

    private function __clone(){
    }

    public function __serialize() : array{
        throw new RuntimeException("A MySQL connection cannot be serialized");
    }

    public function __unserialize(array $data) : void{
        throw new RuntimeException("A MySQL connection cannot be restored from serialized data");
    }

    private function submit(array $statements, bool $transaction) : PromiseInterface{
        if($this->handle === 0){
            return reject(new RuntimeException("The MySQL connection is closed"));
        }

        try{
            $request = json_encode(["statements" => $statements, "transaction" => $transaction], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        }catch(JsonException $exception){
            return reject($exception);
        }

        $job = Native::get()->rx_mysql_submit($this->handle, $request, strlen($request));
        if($job === 0){
            return reject(new RuntimeException("Could not queue the MySQL request"));
        }

        $deferred = new Deferred();
        $expected = count($statements);
        Native::await($job, static function(string $response) use($deferred, $expected) : void{
            try{
                $reply = json_decode($response, true, 32, JSON_THROW_ON_ERROR);
                if(isset($reply["error"])){
                    throw new RuntimeException($reply["error"], $reply["code"] ?? 0);
                }
                if(!isset($reply["results"]) || count($reply["results"]) !== $expected){
                    throw new RuntimeException("The MySQL worker returned an invalid result");
                }
            }catch(Throwable $exception){
                $deferred->reject($exception);
                return;
            }

            $deferred->resolve($reply["results"]);
        });

        return $deferred->promise();
    }
}
