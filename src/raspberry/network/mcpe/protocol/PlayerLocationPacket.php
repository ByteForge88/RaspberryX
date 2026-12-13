<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\math\Vector3;
use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

class PlayerLocationPacket implements Packet{

    private const int COORDINATES = 0;
    private const int HIDE = 1;

    public int $actorUniqueId;

    public ?Vector3 $position;

    public function __construct(int $actorUniqueId = 0, ?Vector3 $position = null){
        $this->actorUniqueId = $actorUniqueId;
        $this->position = $position;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::PLAYER_LOCATION_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $type = $this->position === null ? self::HIDE : self::COORDINATES;
        $writer->writeVarLong($this->actorUniqueId);
        $writer->writeUnsignedVarInt($type);
        $writer->writeVarInt($type);

        if($this->position !== null){
            $writer->writeFloat($this->position->x);
            $writer->writeFloat($this->position->y);
            $writer->writeFloat($this->position->z);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->actorUniqueId = $reader->readVarLong();
        $type = $reader->readUnsignedVarInt();

        if($reader->readVarInt() !== $type){
            throw new UnexpectedValueException("Mismatched player location type");
        }

        $this->position = match($type){
            self::COORDINATES => new Vector3($reader->readFloat(), $reader->readFloat(), $reader->readFloat()),
            self::HIDE => null,
            default => throw new UnexpectedValueException("Unknown player location type {$type}")
        };
    }
}