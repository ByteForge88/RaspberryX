<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class CompletedUsingItemPacket implements Packet{

    public const int EAT = 1;
    public const int CONSUME = 3;

    public int $itemId = 0;
    public int $useMethod = self::CONSUME;

    public static function create(int $itemId, int $useMethod) : self{
        $packet = new self();
        $packet->itemId = $itemId;
        $packet->useMethod = $useMethod;
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::COMPLETED_USING_ITEM_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeShort($this->itemId);
        $writer->writeInt($this->useMethod);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->itemId = $reader->readShort();
        $this->useMethod = $reader->readInt();
    }
}
