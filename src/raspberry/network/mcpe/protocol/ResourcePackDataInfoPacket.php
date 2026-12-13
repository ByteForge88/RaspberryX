<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class ResourcePackDataInfoPacket implements Packet{

    public const int TYPE_RESOURCES = 6;

    public string $packId;

    public int $chunkSize;

    public int $chunkCount;

    public int $size;

    public string $sha256;

    public bool $premium;

    public int $type;

    public function __construct(
        string $packId = "",
        int $chunkSize = 0,
        int $chunkCount = 0,
        int $size = 0,
        string $sha256 = "",
        bool $premium = false,
        int $type = self::TYPE_RESOURCES
    ){
        $this->packId = $packId;
        $this->chunkSize = $chunkSize;
        $this->chunkCount = $chunkCount;
        $this->size = $size;
        $this->sha256 = $sha256;
        $this->premium = $premium;
        $this->type = $type;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::RESOURCE_PACK_DATA_INFO_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeString($this->packId, 256);
        $writer->writeUnsignedInt($this->chunkSize);
        $writer->writeUnsignedInt($this->chunkCount);
        $writer->writeLong($this->size);
        $writer->writeString($this->sha256, 32);
        $writer->writeBool($this->premium);
        $writer->writeByte($this->type);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->packId = $reader->readString(256);
        $this->chunkSize = $reader->readUnsignedInt();
        $this->chunkCount = $reader->readUnsignedInt();
        $this->size = $reader->readLong();
        $this->sha256 = $reader->readString(32);
        $this->premium = $reader->readBool();
        $this->type = $reader->readByte();
    }
}