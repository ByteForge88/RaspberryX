<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class NetworkStackLatencyPacket implements Packet{

    public function __construct(public int $timestamp = 0, public bool $needsResponse = false){}

    public static function getPacketId() : int{
        return ProtocolPacketIds::NETWORK_STACK_LATENCY_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeLong($this->timestamp);
        $writer->writeBool($this->needsResponse);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->timestamp = $reader->readLong();
        $this->needsResponse = $reader->readBool();
    }
}