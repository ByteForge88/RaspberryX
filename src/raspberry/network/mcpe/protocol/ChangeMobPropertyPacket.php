<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use InvalidArgumentException;

class ChangeMobPropertyPacket implements Packet{

    private const int MAX_PROPERTY_NAME_BYTES = 256;
    private const int MAX_STRING_BYTES = 32768;

    public int $actorUniqueId;
    public string $property;
    public bool $boolValue;
    public string $stringValue;
    public int $intValue;
    public float $floatValue;

    public function __construct(int $actorUniqueId = 0, string $property = "", bool $boolValue = false, string $stringValue = "", int $intValue = 0, float $floatValue = 0.0){
        $this->actorUniqueId = $actorUniqueId;
        $this->property = $property;
        $this->boolValue = $boolValue;
        $this->stringValue = $stringValue;
        $this->intValue = $intValue;
        $this->floatValue = $floatValue;
    }

    public static function create(int $actorUniqueId, string $property, bool|string|int|float $value) : self{
        if($property === "" || strlen($property) > self::MAX_PROPERTY_NAME_BYTES){
            throw new InvalidArgumentException("Invalid mob property name");
        }

        if((is_string($value) && strlen($value) > self::MAX_STRING_BYTES) ||
            (is_int($value) && ($value < -0x80000000 || $value > 0x7fffffff)) ||
            (is_float($value) && (!is_finite($value) || abs($value) > 3.4028234663852886e38))){
            throw new InvalidArgumentException("Mob property value is outside the packet limits");
        }

        return new self(
            $actorUniqueId,
            $property,
            is_bool($value) && $value,
            is_string($value) ? $value : "",
            is_int($value) ? $value : 0,
            is_float($value) ? $value : 0.0
        );
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CHANGE_MOB_PROPERTY_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeVarLong($this->actorUniqueId);
        $writer->writeString($this->property, self::MAX_PROPERTY_NAME_BYTES);
        $writer->writeBool($this->boolValue);
        $writer->writeString($this->stringValue, self::MAX_STRING_BYTES);
        $writer->writeVarInt($this->intValue);
        $writer->writeFloat($this->floatValue);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->actorUniqueId = $reader->readVarLong();
        $this->property = $reader->readString(self::MAX_PROPERTY_NAME_BYTES);
        $this->boolValue = $reader->readBool();
        $this->stringValue = $reader->readString(self::MAX_STRING_BYTES);
        $this->intValue = $reader->readVarInt();
        $this->floatValue = $reader->readFloat();
    }
}