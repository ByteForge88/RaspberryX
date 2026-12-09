<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class BlockPickRequestPacket implements Packet{

    public int $x = 0;
    public int $y = 0;
    public int $z = 0;
    public bool $withData = false;
    public int $maxSlots = 0;

    public static function getPacketId() : int{
        return ProtocolPacketIds::BLOCK_PICK_REQUEST_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeVarInt($this->x);
        $writer->writeVarInt($this->y);
        $writer->writeVarInt($this->z);
        $writer->writeBool($this->withData);
        $writer->writeByte($this->maxSlots);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->x = $reader->readVarInt();
        $this->y = $reader->readVarInt();
        $this->z = $reader->readVarInt();
        $this->withData = $reader->readBool();
        $this->maxSlots = $reader->readByte();
    }
}
