<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class ScriptMessagePacket implements Packet{

    public const int MAX_IDENTIFIER_BYTES = 256;
    public const int MAX_MESSAGE_BYTES = 32768;

    public string $identifier;
    public string $message;

    public function __construct(string $identifier = "", string $message = ""){
        $this->identifier = $identifier;
        $this->message = $message;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SCRIPT_MESSAGE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeString($this->identifier, self::MAX_IDENTIFIER_BYTES);
        $writer->writeString($this->message, self::MAX_MESSAGE_BYTES);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->identifier = $reader->readString(self::MAX_IDENTIFIER_BYTES);
        $this->message = $reader->readString(self::MAX_MESSAGE_BYTES);
    }
}