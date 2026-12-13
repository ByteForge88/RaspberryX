<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\protocol\types\block\BlockChangeEntry;

class UpdateBlockSyncedPacket implements Packet{

    public BlockChangeEntry $change;

    public int $layer;

    public function __construct(BlockChangeEntry $change = new BlockChangeEntry, int $layer = 0){
        $this->change = $change;
        $this->layer = $layer;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::UPDATE_BLOCK_SYNCED_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $this->change->writeBlock($writer);
        $writer->writeUnsignedVarInt($this->layer);
        $writer->writeUnsignedVarLong($this->change->actorUniqueId);
        $writer->writeUnsignedVarLong($this->change->syncMessage);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->change = BlockChangeEntry::readBlock($reader);
        $this->layer = $reader->readUnsignedVarInt();
        $this->change->actorUniqueId = $reader->readUnsignedVarLong();
        $this->change->syncMessage = $reader->readUnsignedVarLong();
    }
}