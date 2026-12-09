<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class SetDisplayObjectivePacket implements Packet{

    public string $slot = "";
    public string $objective = "";
    public string $displayName = "";
    public string $criteria = "";
    public int $sortOrder = 0;

    public static function create(string $slot, string $objective, string $displayName = "", string $criteria = "", int $sortOrder = 0) : self{
        $packet = new self;
        $packet->slot = $slot;
        $packet->objective = $objective;
        $packet->displayName = $displayName;
        $packet->criteria = $criteria;
        $packet->sortOrder = $sortOrder;
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SET_DISPLAY_OBJECTIVE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeString($this->slot);
        $writer->writeString($this->objective);
        $writer->writeString($this->displayName);
        $writer->writeString($this->criteria);
        $writer->writeVarInt($this->sortOrder);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->slot = $reader->readString();
        $this->objective = $reader->readString();
        $this->displayName = $reader->readString();
        $this->criteria = $reader->readString();
        $this->sortOrder = $reader->readVarInt();
    }
}
