<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class AnvilDamagePacket implements Packet{

    public int $x = 0;
    public int $y = 0;
    public int $z = 0;

    public static function getPacketId() : int{
        return ProtocolPacketIds::ANVIL_DAMAGE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeVarInt($this->x);
        $writer->writeVarInt($this->y);
        $writer->writeVarInt($this->z);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->x = $reader->readVarInt();
        $this->y = $reader->readVarInt();
        $this->z = $reader->readVarInt();
    }
}
