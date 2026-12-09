<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class ServerSettingsRequestPacket implements Packet{

    public static function getPacketId() : int{
        return ProtocolPacketIds::SERVER_SETTINGS_REQUEST_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
    }

    public function decodePayload(BinaryReader $reader) : void{
    }
}
