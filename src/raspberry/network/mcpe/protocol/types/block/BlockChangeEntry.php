<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types\block;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\protocol\UpdateBlockPacket;

class BlockChangeEntry{

    public function __construct(
        public int $x = 0,
        public int $y = 0,
        public int $z = 0,
        public int $blockNetworkId = 0,
        public int $flags = UpdateBlockPacket::FLAG_NETWORK,
        public int $actorUniqueId = -1,
        public int $syncMessage = 0
    ){}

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