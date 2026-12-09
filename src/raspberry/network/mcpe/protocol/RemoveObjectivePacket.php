<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class RemoveObjectivePacket implements Packet{

    public string $objective = "";

    public static function create(string $objective) : self{
        $packet = new self;
        $packet->objective = $objective;
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::REMOVE_OBJECTIVE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeString($this->objective);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->objective = $reader->readString();
    }
}
