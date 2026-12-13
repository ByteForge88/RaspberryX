<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class ResourcePackChunkDataPacket implements Packet{

    public string $packId;

    public int $index;

    public int $offset;

    public string $data;

    public function __construct(string $packId = "", int $index = 0, int $offset = 0, string $data = ""){
        $this->packId = $packId;
        $this->index = $index;
        $this->offset = $offset;
        $this->data = $data;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::RESOURCE_PACK_CHUNK_DATA_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeString($this->packId, 256);
        $writer->writeUnsignedInt($this->index);
        $writer->writeLong($this->offset);
        $writer->writeString($this->data);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->packId = $reader->readString(256);
        $this->index = $reader->readUnsignedInt();
        $this->offset = $reader->readLong();
        $this->data = $reader->readString();
    }
}