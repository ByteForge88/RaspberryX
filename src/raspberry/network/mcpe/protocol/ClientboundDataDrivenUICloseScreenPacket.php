<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class ClientboundDataDrivenUICloseScreenPacket implements Packet{

    public ?int $formId;

    public function __construct(?int $formId = null){
        $this->formId = $formId;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CLIENTBOUND_DATA_DRIVEN_UI_CLOSE_SCREEN_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeBool($this->formId !== null);

        if($this->formId !== null){
            $writer->writeUnsignedInt($this->formId);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->formId = $reader->readBool() ? $reader->readUnsignedInt() : null;
    }
}