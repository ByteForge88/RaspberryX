<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class ServerboundDataDrivenScreenClosedPacket implements Packet{

    public int $formId;
    public string $closeReason;

    public function __construct(int $formId = 0, string $closeReason = ""){
        $this->formId = $formId;
        $this->closeReason = $closeReason;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SERVERBOUND_DATA_DRIVEN_SCREEN_CLOSED_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedInt($this->formId);
        $writer->writeString($this->closeReason);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->formId = $reader->readUnsignedInt();
        $this->closeReason = $reader->readString();
    }
}