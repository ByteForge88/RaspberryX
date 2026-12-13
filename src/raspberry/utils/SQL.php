<?php

declare(strict_types=1);

namespace raspberry\utils;

use InvalidArgumentException;
use LogicException;

use React\Promise\PromiseInterface;

use function array_key_first;
use function array_is_list;
use function bin2hex;
use function in_array;
use function is_int;
use function ksort;
use function preg_replace;

/**
 * A reusable statement and its bindings. Rust prepares and runs it on execute().
 */
class SQL{

    public const int EXPLAIN_MODE_PREPARED = 0;
    public const int EXPLAIN_MODE_EXPLAIN = 1;
    public const int EXPLAIN_MODE_EXPLAIN_QUERY_PLAN = 2;

    private ?int $explainMode = null;
    private int $pending = 0;

    private ?string $sql = null;

    /** @var array<int|string, array{mixed, int|null}> */
    private array $bindings = [];

    private SQLite3|MySQL $connection;

    public function __construct(SQLite3|MySQL $connection){
        $this->connection = $connection;
    }

    public function prepare(string $sql) : self{
        $this->sql = $sql;
        $this->explainMode = null;
        $this->clear();
        return $this;
    }

    public function bindValue(int|string $param, mixed $value, ?int $type = null) : bool{
        $this->bindings[self::parameterKey($param)] = [$value, $type];
        return true;
    }

    public function bindParam(int|string $param, mixed &$value, ?int $type = null) : bool{
        $this->bindings[self::parameterKey($param)] = [&$value, $type];
        return true;
    }

    /**
     * @return PromiseInterface<SQLite3Result|array|false>
     */
    public function execute() : PromiseInterface{
        $query = $this->connection->query($this->statement(), $this->parameters());
        ++$this->pending;
        return $query->finally(function() : void{
            --$this->pending;
        });
    }

    public function setExplain(int $mode) : bool{
        if(!$this->connection instanceof SQLite3 || !in_array($mode, [0, 1, 2], true)){
            return false;
        }

        $this->explainMode = $mode;
        return true;
    }

    public function explain() : PromiseInterface{
        return $this->inspect("explain");
    }

    public function getSQL(bool $expand = false) : string|PromiseInterface{
        if(!$expand){
            return $this->statement();
        }

        $params = $this->parameters();
        return $this->inspect("sql", $params === [] ? null : $params);
    }

    public function readOnly() : PromiseInterface{
        return $this->inspect("readOnly");
    }

    public function paramCount() : PromiseInterface{
        return $this->inspect("paramCount");
    }

    public function busy() : bool{
        return $this->pending > 0;
    }

    public function reset() : bool{
        return $this->sql !== null;
    }

    private function inspect(string $key, ?array $params = null) : PromiseInterface{
        if(!$this->connection instanceof SQLite3){
            throw new LogicException("SQLite statement inspection needs a SQLite connection");
        }

        return $this->connection->inspect($this->statement(), $params)
            ->then(static fn(array|false $result) : mixed => $result === false ? false : $result[$key]);
    }

    private function statement() : string{
        $sql = $this->sql ?? throw new LogicException("Prepare a SQL statement before executing it");

        if($this->explainMode === null){
            return $sql;
        }

        $sql = preg_replace('/^\s*EXPLAIN(?:\s+QUERY\s+PLAN)?\s+/i', "", $sql) ?? $sql;
        return match($this->explainMode){
            self::EXPLAIN_MODE_EXPLAIN => "EXPLAIN " . $sql,
            self::EXPLAIN_MODE_EXPLAIN_QUERY_PLAN => "EXPLAIN QUERY PLAN " . $sql,
            default => $sql
        };
    }

    private function parameters() : array{
        $params = [];
        foreach($this->bindings as $key => [$value, $type]){
            $params[$key] = self::parameterValue($value, $type);
        }

        ksort($params);
        if($params !== [] && is_int(array_key_first($params)) && !array_is_list($params)){
            throw new InvalidArgumentException("Bind consecutive positional parameters starting at 1");
        }

        return $params;
    }

    public function clear() : bool{
        $this->bindings = [];
        return true;
    }

    public function close() : bool{
        $this->sql = null;
        return $this->clear();
    }

    private static function parameterKey(int|string $param) : int|string{
        if(is_int($param)){
            return $param > 0 ? $param - 1 : throw new InvalidArgumentException("SQL parameter indexes start at 1");
        }

        if($param === ""){
            throw new InvalidArgumentException("SQL parameter name cannot be empty");
        }

        return in_array($param[0], [":", "@", "$", "?"], true) ? $param : ":" . $param;
    }

    private static function parameterValue(mixed $value, ?int $type) : mixed{
        if($value === null || $type === SQLite3::NULL){
            return null;
        }

        return match($type){
            null => $value,
            SQLite3::INTEGER => (int) $value,
            SQLite3::FLOAT => (float) $value,
            SQLite3::TEXT => (string) $value,
            SQLite3::BLOB => ["blob" => bin2hex($value)],
            default => throw new InvalidArgumentException("Unknown SQLite parameter type")
        };
    }
}