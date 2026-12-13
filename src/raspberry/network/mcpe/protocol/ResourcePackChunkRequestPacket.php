<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class ResourcePackChunkRequestPacket implements Packet{

    public string $packId;

    public int $index;

    public function __construct(string $packId = "", int $index = 0){
        $this->packId = $packId;
        $this->index = $index;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::RESOURCE_PACK_CHUNK_REQUEST_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeString($this->packId, 256);
        $writer->writeInt($this->index);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->packId = $reader->readString(256);
        $this->index = $reader->readInt();
    }
}