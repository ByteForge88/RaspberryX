<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use InvalidArgumentException;
use UnexpectedValueException;

use function is_finite;
use function strlen;

final readonly class DataStoreEntry{

    public const int MAX_UPDATE_STRING_LENGTH = 5000;

    private const int MAX_NAME_LENGTH = 2000;
    private const int NUMBER = 0;
    private const int BOOLEAN = 1;
    private const int STRING = 2;

    public string $name;
    public float|bool|string|null $value;
    public int $updateCount;
    public DataStoreOperation $operation;

    public function __construct(string $name, float|bool|string|null $value, int $updateCount = 1, DataStoreOperation $operation = DataStoreOperation::CHANGE){
        if($name === "" || strlen($name) > self::MAX_NAME_LENGTH ||
            ($value === null) !== ($operation === DataStoreOperation::REMOVE) ||
            (is_float($value) && !is_finite($value)) ||
            (is_string($value) && strlen($value) > self::getStringLimit($operation)) ||
            $updateCount < 0 || $updateCount > 0xfffffffe){
            throw new InvalidArgumentException("Invalid data store entry");
        }

        $this->name = $name;
        $this->value = $value;
        $this->updateCount = $updateCount;
        $this->operation = $operation;
    }

    public static function read(BinaryReader $reader, DataStoreOperation $operation) : self{
        $name = $reader->readString(self::MAX_NAME_LENGTH);

        if($operation === DataStoreOperation::REMOVE){
            return new self($name, null, 0, $operation);
        }

        $count = $operation === DataStoreOperation::CHANGE ? $reader->readUnsignedInt() : 0;
        $value = match($reader->readUnsignedVarInt()){
            self::NUMBER => $reader->readDouble(),
            self::BOOLEAN => $reader->readBool(),
            self::STRING => $reader->readString(self::getStringLimit($operation)),
            default => throw new UnexpectedValueException("Unknown data store value type")
        };

        if($operation === DataStoreOperation::UPDATE){
            $count = $reader->readUnsignedInt();
        }

        return new self($name, $value, $count, $operation);
    }

    public function write(BinaryWriter $writer) : void{
        $writer->writeString($this->name, self::MAX_NAME_LENGTH);

        if($this->operation === DataStoreOperation::REMOVE){
            return;
        }

        if($this->operation === DataStoreOperation::CHANGE){
            $writer->writeUnsignedInt($this->updateCount);
        }

        if(is_float($this->value)){
            $writer->writeUnsignedVarInt(self::NUMBER);
            $writer->writeDouble($this->value);
        }elseif(is_bool($this->value)){
            $writer->writeUnsignedVarInt(self::BOOLEAN);
            $writer->writeBool($this->value);
        }else{
            $writer->writeUnsignedVarInt(self::STRING);
            $writer->writeString($this->value, self::getStringLimit($this->operation));
        }

        if($this->operation === DataStoreOperation::UPDATE){
            $writer->writeUnsignedInt($this->updateCount);
        }
    }

    private static function getStringLimit(DataStoreOperation $operation) : int{
        return $operation === DataStoreOperation::UPDATE ? self::MAX_UPDATE_STRING_LENGTH : 1048576;
    }
}