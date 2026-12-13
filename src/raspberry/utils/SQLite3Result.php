<?php

declare(strict_types=1);

namespace raspberry\utils;

use ArrayAccess;
use InvalidArgumentException;
use LogicException;

use function array_key_exists;
use function count;
use function hex2bin;
use function is_array;
use function is_float;
use function is_int;

/**
 * A buffered result. Cursor operations use the rows already received from the worker.
 *
 * @implements ArrayAccess<string, mixed>
 */
class SQLite3Result implements ArrayAccess{

    private int $offset = 0;

    private array $result;

    public function __construct(array $result){
        $this->result = $result;
    }

    public function numColumns() : int{
        return count($this->result["columns"]);
    }

    public function numRows() : int{
        return count($this->result["rows"]);
    }

    public function columnName(int $column) : string|false{
        return $this->result["columns"][$column] ?? false;
    }

    public function columnType(int $column) : int|false{
        $row = $this->result["rows"][$this->offset - 1] ?? [];

        if(!array_key_exists($column, $row)){
            return false;
        }

        $value = $row[$column];
        return match(true){
            $value === null => SQLite3::NULL,
            is_int($value) => SQLite3::INTEGER,
            is_float($value) => SQLite3::FLOAT,
            is_array($value) => SQLite3::BLOB,
            default => SQLite3::TEXT
        };
    }

    public function fetchArray(int $mode = SQLite3::BOTH) : array|false{
        if($mode !== SQLite3::ASSOC && $mode !== SQLite3::NUM && $mode !== SQLite3::BOTH){
            throw new InvalidArgumentException("Invalid SQLite result mode");
        }

        $row = $this->result["rows"][$this->offset] ?? null;
        if($row === null){
            return false;
        }

        ++$this->offset;
        $result = [];
        foreach($row as $index => $value){
            if(is_array($value)){
                $value = hex2bin($value["blob"]);
            }

            if(($mode & SQLite3::NUM) !== 0){
                $result[$index] = $value;
            }
            if(($mode & SQLite3::ASSOC) !== 0){
                $result[$this->result["columns"][$index]] = $value;
            }
        }
        return $result;
    }

    public function reset() : bool{
        $this->offset = 0;
        return true;
    }

    public function finalize() : bool{
        $this->result = ["columns" => [], "rows" => [], "changes" => 0, "lastInsertId" => 0];
        return $this->reset();
    }

    public function offsetExists(mixed $offset) : bool{
        return isset($this->result[$offset]);
    }

    public function offsetGet(mixed $offset) : mixed{
        return $this->result[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value) : void{
        throw new LogicException("SQLite results are read-only");
    }

    public function offsetUnset(mixed $offset) : void{
        throw new LogicException("SQLite results are read-only");
    }
}