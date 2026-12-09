<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class ModalFormResponsePacket implements Packet{

    public const int USER_CLOSED = 0;
    public const int USER_BUSY = 1;

    public int $formId = 0;
    public ?string $responseData = null;
    public ?int $cancelReason = null;

    public static function getPacketId() : int{
        return ProtocolPacketIds::MODAL_FORM_RESPONSE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarInt($this->formId);
        $writer->writeBool($this->responseData !== null);

        if($this->responseData !== null){
            $writer->writeString($this->responseData);
        }

        $writer->writeBool($this->cancelReason !== null);

        if($this->cancelReason !== null){
            $writer->writeByte($this->cancelReason);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->formId = $reader->readUnsignedVarInt();
        $this->responseData = $reader->readBool() ? $reader->readString() : null;
        $this->cancelReason = $reader->readBool() ? $reader->readByte() : null;
    }
}
