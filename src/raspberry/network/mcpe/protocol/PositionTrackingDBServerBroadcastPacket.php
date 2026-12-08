<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\nbt\NbtSerializer;
use raspberry\nbt\tag\CompoundTag;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class PositionTrackingDBServerBroadcastPacket implements Packet{

    public const int ACTION_UPDATE = 0;
    public const int ACTION_DESTROY = 1;
    public const int ACTION_NOT_FOUND = 2;

    public int $action = self::ACTION_NOT_FOUND;
    public int $trackingId = 0;

    public CompoundTag $nbt;

    public function __construct(){
        $this->nbt = new CompoundTag();
    }

    public static function create(int $action, int $trackingId, ?CompoundTag $nbt = null) : self{
        $packet = new self();
        $packet->action = $action;
        $packet->trackingId = $trackingId;
        $packet->nbt = $nbt ?? new CompoundTag();
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::POSITION_TRACKING_DB_SERVER_BROADCAST_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeByte($this->action);
        $writer->writeVarInt($this->trackingId);
        $writer->writeBytes(NbtSerializer::network()->write($this->nbt));
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->action = $reader->readByte();
        $this->trackingId = $reader->readVarInt();
        $this->nbt = NbtSerializer::network()->readFrom($reader);
    }
}
