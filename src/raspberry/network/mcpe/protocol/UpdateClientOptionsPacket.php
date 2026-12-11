<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class UpdateClientOptionsPacket implements Packet{

    public function __construct(public ?int $graphicsMode = null, public ?bool $filterProfanity = null){}

    public static function getPacketId() : int{
        return ProtocolPacketIds::UPDATE_CLIENT_OPTIONS_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeBool($this->graphicsMode !== null);

        if($this->graphicsMode !== null){
            $writer->writeByte($this->graphicsMode);
        }

        $writer->writeBool($this->filterProfanity !== null);

        if($this->filterProfanity !== null){
            $writer->writeBool($this->filterProfanity);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->graphicsMode = $reader->readBool() ? $reader->readByte() : null;
        $this->filterProfanity = $reader->readBool() ? $reader->readBool() : null;
    }
}
