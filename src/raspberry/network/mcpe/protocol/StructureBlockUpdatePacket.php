<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use raspberry\network\mcpe\protocol\types\StructureEditorData;

class StructureBlockUpdatePacket implements Packet{

    public int $x;

    public int $y;

    public int $z;

    public StructureEditorData $data;

    public bool $shouldTrigger;

    public bool $waterlogged;

    public bool $keepStructureVoid;

    public function __construct(int $x = 0, int $y = 0, int $z = 0, ?StructureEditorData $data = null, bool $shouldTrigger = false,
        bool $waterlogged = false, bool $keepStructureVoid = false){
        $this->x = $x;
        $this->y = $y;
        $this->z = $z;
        $this->data = $data ?? new StructureEditorData();
        $this->shouldTrigger = $shouldTrigger;
        $this->waterlogged = $waterlogged;
        $this->keepStructureVoid = $keepStructureVoid;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::STRUCTURE_BLOCK_UPDATE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeVarInt($this->x);
        $writer->writeVarInt($this->y);
        $writer->writeVarInt($this->z);
        $this->data->write($writer);
        $writer->writeBool($this->shouldTrigger);
        $writer->writeBool($this->waterlogged);
        $writer->writeBool($this->keepStructureVoid);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->x = $reader->readVarInt();
        $this->y = $reader->readVarInt();
        $this->z = $reader->readVarInt();
        $this->data = StructureEditorData::read($reader);
        $this->shouldTrigger = $reader->readBool();
        $this->waterlogged = $reader->readBool();
        $this->keepStructureVoid = $reader->readBool();
    }
}