<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class TickingAreasLoadStatusPacket implements Packet{

    public bool $waitingForPreload;

    public function __construct(bool $waitingForPreload = false){
        $this->waitingForPreload = $waitingForPreload;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::TICKING_AREAS_LOAD_STATUS_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeBool($this->waitingForPreload);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->waitingForPreload = $reader->readBool();
    }
}