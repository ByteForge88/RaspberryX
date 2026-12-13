<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

class RequestAbilityPacket implements Packet{

    public const int FLYING = 9;

    private const int UNSET = 0;
    private const int BOOL = 1;
    private const int FLOAT = 2;

    public int $ability;

    public bool|float|null $value;

    public function __construct(int $ability = 0, bool|float|null $value = null){
        $this->ability = $ability;
        $this->value = $value;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::REQUEST_ABILITY_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeVarInt($this->ability);
        $writer->writeByte(match(true){
            $this->value === null => self::UNSET,
            is_bool($this->value) => self::BOOL,
            default => self::FLOAT
        });
        $writer->writeBool($this->value === true);
        $writer->writeFloat(is_float($this->value) ? $this->value : 0.0);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->ability = $reader->readVarInt();
        $type = $reader->readByte();
        $bool = $reader->readBool();
        $float = $reader->readFloat();

        $this->value = match($type){
            self::UNSET => null,
            self::BOOL => $bool,
            self::FLOAT => $float,
            default => throw new UnexpectedValueException("Invalid ability value type")
        };
    }
}