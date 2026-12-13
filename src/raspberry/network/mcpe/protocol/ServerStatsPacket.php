<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class ServerStatsPacket implements Packet{

    public float $serverTime;
    public float $networkTime;

    public function __construct(float $serverTime = 0.0, float $networkTime = 0.0){
        $this->serverTime = $serverTime;
        $this->networkTime = $networkTime;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SERVER_STATS_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeFloat($this->serverTime);
        $writer->writeFloat($this->networkTime);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->serverTime = $reader->readFloat();
        $this->networkTime = $reader->readFloat();
    }
}