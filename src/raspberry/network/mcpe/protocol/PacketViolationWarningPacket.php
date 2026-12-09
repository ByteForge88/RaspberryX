<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class PacketViolationWarningPacket implements Packet{

    public int $type = 0;

    public int $severity = 0;

    public int $packetId = 0;

    public string $context = "";

    public static function getPacketId() : int{
        return ProtocolPacketIds::PACKET_VIOLATION_WARNING_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeVarInt($this->type);
        $writer->writeVarInt($this->severity);
        $writer->writeVarInt($this->packetId);
        $writer->writeString($this->context);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->type = $reader->readVarInt();
        $this->severity = $reader->readVarInt();
        $this->packetId = $reader->readVarInt();
        $this->context = $reader->readString();
    }
}
