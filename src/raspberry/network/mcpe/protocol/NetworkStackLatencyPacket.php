<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class NetworkStackLatencyPacket implements Packet{

    public int $timestamp;

    public bool $needsResponse;

    public function __construct(int $timestamp = 0, bool $needsResponse = false){
        $this->timestamp = $timestamp;
        $this->needsResponse = $needsResponse;
    }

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