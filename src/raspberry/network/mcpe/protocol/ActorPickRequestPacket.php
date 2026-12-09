<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class ActorPickRequestPacket implements Packet{

    public int $actorUniqueId = 0;
    public int $maxSlots = 0;
    public bool $withData = false;

    public static function getPacketId() : int{
        return ProtocolPacketIds::ACTOR_PICK_REQUEST_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeLong($this->actorUniqueId);
        $writer->writeByte($this->maxSlots);
        $writer->writeBool($this->withData);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->actorUniqueId = $reader->readLong();
        $this->maxSlots = $reader->readByte();
        $this->withData = $reader->readBool();
    }
}
