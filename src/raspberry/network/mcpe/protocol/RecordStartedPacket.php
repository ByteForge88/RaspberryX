<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class RecordStartedPacket implements Packet{

    public int $x = 0;
    public int $y = 0;
    public int $z = 0;
    public int $soundHandle = 0;

    public static function create(int $x, int $y, int $z, int $soundHandle) : self{
        $packet = new self();
        $packet->x = $x;
        $packet->y = $y;
        $packet->z = $z;
        $packet->soundHandle = $soundHandle;
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::RECORD_STARTED_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeVarInt($this->x);
        $writer->writeVarInt($this->y);
        $writer->writeVarInt($this->z);
        $writer->writeLong($this->soundHandle);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->x = $reader->readVarInt();
        $this->y = $reader->readVarInt();
        $this->z = $reader->readVarInt();
        $this->soundHandle = $reader->readLong();
    }
}
