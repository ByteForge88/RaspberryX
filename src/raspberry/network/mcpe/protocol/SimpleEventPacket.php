<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use raspberry\network\mcpe\protocol\types\SimpleEventType;

use UnexpectedValueException;

class SimpleEventPacket implements Packet{

    public SimpleEventType $type;

    public function __construct(SimpleEventType $type = SimpleEventType::UNINITIALIZED){
        $this->type = $type;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SIMPLE_EVENT_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedShort($this->type->value);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->type = SimpleEventType::tryFrom($reader->readUnsignedShort()) ?? throw new UnexpectedValueException("Invalid simple event type");
    }
}