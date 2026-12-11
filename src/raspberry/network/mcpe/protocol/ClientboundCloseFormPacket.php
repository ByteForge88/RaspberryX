<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class ClientboundCloseFormPacket implements Packet{

    public static function getPacketId() : int{
        return ProtocolPacketIds::CLIENTBOUND_CLOSE_FORM_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
    }

    public function decodePayload(BinaryReader $reader) : void{
    }
}
