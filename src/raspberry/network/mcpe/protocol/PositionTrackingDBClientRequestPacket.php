<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class PositionTrackingDBClientRequestPacket implements Packet{

    public const int ACTION_QUERY = 0;

    public int $action = self::ACTION_QUERY;
    public int $trackingId = 0;

    public static function getPacketId() : int{
        return ProtocolPacketIds::POSITION_TRACKING_DB_CLIENT_REQUEST_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeByte($this->action);
        $writer->writeVarInt($this->trackingId);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->action = $reader->readByte();
        $this->trackingId = $reader->readVarInt();
    }
}
