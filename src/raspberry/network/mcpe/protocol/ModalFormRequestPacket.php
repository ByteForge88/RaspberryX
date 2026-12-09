<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class ModalFormRequestPacket implements Packet{

    public int $formId = 0;
    public string $formData = "";

    public static function create(int $formId, string $formData) : static{
        $packet = new static;
        $packet->formId = $formId;
        $packet->formData = $formData;
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::MODAL_FORM_REQUEST_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarInt($this->formId);
        $writer->writeString($this->formData);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->formId = $reader->readUnsignedVarInt();
        $this->formData = $reader->readString();
    }
}
