<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class EmotePacket implements Packet{

    public const int SERVER_SIDE = 1;
    public const int MUTE_CHAT = 2;

    public int $actorRuntimeId = 0;
    public string $emoteId = "";
    public int $lengthTicks = 0;
    public string $xuid = "";
    public string $platformId = "";
    public int $flags = 0;

    public static function create(int $actorRuntimeId, string $emoteId, int $lengthTicks, string $xuid, int $flags) : self{
        $packet = new self();
        $packet->actorRuntimeId = $actorRuntimeId;
        $packet->emoteId = $emoteId;
        $packet->lengthTicks = $lengthTicks;
        $packet->xuid = $xuid;
        $packet->flags = $flags;
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::EMOTE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarLong($this->actorRuntimeId);
        $writer->writeString($this->emoteId, 128);
        $writer->writeUnsignedVarInt($this->lengthTicks);
        $writer->writeString($this->xuid, 256);
        $writer->writeString($this->platformId, 256);
        $writer->writeByte($this->flags);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->actorRuntimeId = $reader->readUnsignedVarLong();
        $this->emoteId = $reader->readString(128);
        $this->lengthTicks = $reader->readUnsignedVarInt();
        $this->xuid = $reader->readString(256);
        $this->platformId = $reader->readString(256);
        $this->flags = $reader->readByte();
    }
}
