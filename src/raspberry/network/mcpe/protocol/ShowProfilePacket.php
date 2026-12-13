<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class ShowProfilePacket implements Packet{

    public string $xuid;

    public function __construct(string $xuid = ""){
        $this->xuid = $xuid;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SHOW_PROFILE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeString($this->xuid, 20);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->xuid = $reader->readString(20);
    }
}