<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use raspberry\network\mcpe\protocol\types\StructureTemplateResponseType;

use raspberry\world\structure\StructureTemplate;

use UnexpectedValueException;

final readonly class StructureTemplateDataResponsePacket implements Packet{

    public string $name;
    public StructureTemplateResponseType $type;
    public ?StructureTemplate $template;

    public function __construct(string $name = "", StructureTemplateResponseType $type = StructureTemplateResponseType::NONE, ?StructureTemplate $template = null){
        $this->name = $name;
        $this->type = $type;
        $this->template = $template;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::STRUCTURE_TEMPLATE_DATA_RESPONSE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeString($this->name, StructureTemplateDataRequestPacket::MAX_NAME_BYTES);
        $writer->writeBool($this->template !== null);

        if($this->template !== null){
            $writer->writeBytes($this->template->getNetworkData());
        }

        $writer->writeByte($this->type->value);
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException("StructureTemplateDataResponsePacket is server-to-client only");
    }
}