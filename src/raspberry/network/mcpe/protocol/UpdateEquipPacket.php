<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\nbt\NbtSerializer;
use raspberry\nbt\tag\CompoundTag;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class UpdateEquipPacket implements Packet{

    public int $windowId;

    public int $type;

    public int $size;

    public int $actorUniqueId;

    public CompoundTag $data;

    public function __construct(int $windowId = 0, int $type = 0, int $size = 0, int $actorUniqueId = -1, ?CompoundTag $data = null){
        $this->windowId = $windowId;
        $this->type = $type;
        $this->size = $size;
        $this->actorUniqueId = $actorUniqueId;
        $this->data = $data ?? new CompoundTag();
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::UPDATE_EQUIP_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeByte($this->windowId);
        $writer->writeByte($this->type);
        $writer->writeVarInt($this->size);
        $writer->writeVarLong($this->actorUniqueId);
        $writer->writeBytes(NbtSerializer::network()->write($this->data));
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->windowId = $reader->readByte();
        $this->type = $reader->readByte();
        $this->size = $reader->readVarInt();
        $this->actorUniqueId = $reader->readVarLong();
        $this->data = NbtSerializer::network()->readFrom($reader);
    }
}