<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class ShowCreditsPacket implements Packet{

    public const int START = 0;
    public const int END = 1;

    public int $actorRuntimeId;

    public int $status;

    public function __construct(int $actorRuntimeId = 0, int $status = self::START){
        $this->actorRuntimeId = $actorRuntimeId;
        $this->status = $status;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SHOW_CREDITS_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarLong($this->actorRuntimeId);
        $writer->writeVarInt($this->status);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->actorRuntimeId = $reader->readUnsignedVarLong();
        $this->status = $reader->readVarInt();
    }
}