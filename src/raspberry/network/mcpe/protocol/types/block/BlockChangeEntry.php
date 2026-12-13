<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types\block;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\protocol\UpdateBlockPacket;

class BlockChangeEntry{

    public int $x;

    public int $y;

    public int $z;

    public int $blockNetworkId;

    public int $flags;

    public int $actorUniqueId;

    public int $syncMessage;

    public function __construct(
        int $x = 0,
        int $y = 0,
        int $z = 0,
        int $blockNetworkId = 0,
        int $flags = UpdateBlockPacket::FLAG_NETWORK,
        int $actorUniqueId = -1,
        int $syncMessage = 0
    ){
        $this->x = $x;
        $this->y = $y;
        $this->z = $z;
        $this->blockNetworkId = $blockNetworkId;
        $this->flags = $flags;
        $this->actorUniqueId = $actorUniqueId;
        $this->syncMessage = $syncMessage;
    }

    public function writeBlock(BinaryWriter $writer) : void{
        $writer->writeVarInt($this->x);
        $writer->writeVarInt($this->y);
        $writer->writeVarInt($this->z);
        $writer->writeUnsignedVarInt($this->blockNetworkId & 0xffffffff);
        $writer->writeUnsignedVarInt($this->flags);
    }

    public static function readBlock(BinaryReader $reader) : self{
        return new self($reader->readVarInt(), $reader->readVarInt(), $reader->readVarInt(),
            $reader->readUnsignedVarInt(), $reader->readUnsignedVarInt());
    }

    public function write(BinaryWriter $writer) : void{
        $this->writeBlock($writer);
        $writer->writeUnsignedVarLong($this->actorUniqueId);
        $writer->writeUnsignedVarInt($this->syncMessage);
    }

    public static function read(BinaryReader $reader) : self{
        $entry = self::readBlock($reader);
        $entry->actorUniqueId = $reader->readUnsignedVarLong();
        $entry->syncMessage = $reader->readUnsignedVarInt();
        return $entry;
    }
}