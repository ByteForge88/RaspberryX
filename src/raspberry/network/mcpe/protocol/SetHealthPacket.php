<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class SetHealthPacket implements Packet{

    public int $health;

    public function __construct(int $health = 0){
        $this->health = $health;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SET_HEALTH_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeVarInt($this->health);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->health = $reader->readVarInt();
    }
}