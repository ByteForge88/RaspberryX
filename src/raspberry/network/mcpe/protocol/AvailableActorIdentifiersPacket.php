<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

final readonly class AvailableActorIdentifiersPacket implements Packet{

    public string $data;

    public function __construct(string $data = ""){
        $this->data = $data;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::AVAILABLE_ACTOR_IDENTIFIERS_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeBytes($this->data);
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException("AvailableActorIdentifiersPacket is server-to-client only");
    }
}