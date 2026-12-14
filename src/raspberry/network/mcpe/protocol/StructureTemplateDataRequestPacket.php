<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use raspberry\network\mcpe\protocol\types\StructureSettings;
use raspberry\network\mcpe\protocol\types\StructureTemplateRequestOperation;

use UnexpectedValueException;

class StructureTemplateDataRequestPacket implements Packet{

    public const int MAX_NAME_BYTES = 256;

    public string $name;
    public int $x;
    public int $y;
    public int $z;
    public StructureSettings $settings;
    public StructureTemplateRequestOperation $operation;

    public function __construct(
        string $name = "",
        int $x = 0,
        int $y = 0,
        int $z = 0,
        ?StructureSettings $settings = null,
        StructureTemplateRequestOperation $operation = StructureTemplateRequestOperation::NONE
    ){
        $this->name = $name;
        $this->x = $x;
        $this->y = $y;
        $this->z = $z;
        $this->settings = $settings ?? new StructureSettings();
        $this->operation = $operation;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::STRUCTURE_TEMPLATE_DATA_REQUEST_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeString($this->name, self::MAX_NAME_BYTES);
        $writer->writeVarInt($this->x);
        $writer->writeVarInt($this->y);
        $writer->writeVarInt($this->z);
        $this->settings->write($writer);
        $writer->writeByte($this->operation->value);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->name = $reader->readString(self::MAX_NAME_BYTES);
        $this->x = $reader->readVarInt();
        $this->y = $reader->readVarInt();
        $this->z = $reader->readVarInt();
        $this->settings = StructureSettings::read($reader);
        $this->operation = StructureTemplateRequestOperation::tryFrom($reader->readByte()) ??
            throw new UnexpectedValueException("Unknown structure template request operation");
    }
}