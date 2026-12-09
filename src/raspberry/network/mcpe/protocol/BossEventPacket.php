<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class BossEventPacket implements Packet{

    public const int TYPE_SHOW = 0;
    public const int TYPE_PLAYER_ADDED = 1;
    public const int TYPE_HIDE = 2;
    public const int TYPE_PLAYER_REMOVED = 3;
    public const int TYPE_PROGRESS = 4;
    public const int TYPE_TITLE = 5;
    public const int TYPE_PROPERTIES = 6;
    public const int TYPE_STYLE = 7;
    public const int TYPE_QUERY = 8;

    public int $actorUniqueId = 0;
    public int $type = self::TYPE_SHOW;
    public string $title = "";
    public string $filteredTitle = "";
    public float $progress = 0.0;
    public int $color = 0;
    public int $overlay = 0;

    public static function create(int $actorUniqueId, int $type, string $title = "", float $progress = 0.0, int $color = 0, int $overlay = 0, string $filteredTitle = "") : self{
        $packet = new self;
        $packet->actorUniqueId = $actorUniqueId;
        $packet->type = $type;
        $packet->title = $title;
        $packet->filteredTitle = $filteredTitle;
        $packet->progress = $progress;
        $packet->color = $color;
        $packet->overlay = $overlay;
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::BOSS_EVENT_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeVarLong($this->actorUniqueId);
        $writer->writeByte($this->type);
        $writer->writeString($this->title);
        $writer->writeString($this->filteredTitle);
        $writer->writeFloat($this->progress);
        $writer->writeByte($this->color);
        $writer->writeByte($this->overlay);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->actorUniqueId = $reader->readVarLong();
        $this->type = $reader->readByte();
        $this->title = $reader->readString(256);
        $this->filteredTitle = $reader->readString(256);
        $this->progress = $reader->readFloat();
        $this->color = $reader->readByte();
        $this->overlay = $reader->readByte();
    }
}
