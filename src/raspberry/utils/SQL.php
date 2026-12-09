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

/**
 * A reusable statement and its bindings. Rust prepares and runs it on execute().
 */
class SQL{

    private ?string $sql = null;

    /** @var array<int|string, array{mixed, int|null}> */
    private array $bindings = [];

    public function __construct(private SQLite3 $connection){
    }

    public function prepare(string $sql) : self{
        $this->sql = $sql;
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
     * @return PromiseInterface<array{columns: list<string>, rows: list<array>, changes: int, lastInsertId: int}>
     */
    public function execute() : PromiseInterface{
        if($this->sql === null){
            throw new LogicException("Prepare a SQL statement before executing it");
        }

        $params = [];
        foreach($this->bindings as $key => [$value, $type]){
            $params[$key] = self::parameterValue($value, $type);
        }

        ksort($params);
        if($params !== [] && is_int(array_key_first($params)) && !array_is_list($params)){
            throw new InvalidArgumentException("Bind consecutive positional parameters starting at 1");
        }

        return $this->connection->query($this->sql, $params);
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
