<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class SetCommandsEnabledPacket implements Packet{

    public bool $enabled;

    public function __construct(bool $enabled = true){
        $this->enabled = $enabled;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SET_COMMANDS_ENABLED_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeBool($this->enabled);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->enabled = $reader->readBool();
    }
}