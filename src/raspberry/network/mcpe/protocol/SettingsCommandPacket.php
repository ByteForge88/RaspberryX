<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class SettingsCommandPacket implements Packet{

    public string $command;
    public bool $suppressOutput;

    public function __construct(string $command = "", bool $suppressOutput = false){
        $this->command = $command;
        $this->suppressOutput = $suppressOutput;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SETTINGS_COMMAND_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeString($this->command, CommandRequestPacket::MAX_LENGTH);
        $writer->writeBool($this->suppressOutput);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->command = $reader->readString(CommandRequestPacket::MAX_LENGTH);
        $this->suppressOutput = $reader->readBool();
    }
}