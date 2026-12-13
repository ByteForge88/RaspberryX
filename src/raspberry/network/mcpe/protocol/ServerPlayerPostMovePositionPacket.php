<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class ServerPlayerPostMovePositionPacket implements Packet{

    public float $x;
    public float $y;
    public float $z;

    public function __construct(float $x = 0.0, float $y = 0.0, float $z = 0.0){
        $this->x = $x;
        $this->y = $y;
        $this->z = $z;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SERVER_PLAYER_POST_MOVE_POSITION_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeFloat($this->x);
        $writer->writeFloat($this->y);
        $writer->writeFloat($this->z);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->x = $reader->readFloat();
        $this->y = $reader->readFloat();
        $this->z = $reader->readFloat();
    }
}