<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\inventory\FurnaceOptions;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class SetPlayerFurnaceOptionsPacket implements Packet{

    public int $furnaceType = FurnaceOptions::NONE;
    public FurnaceOptions $options;

    public static function create(int $furnaceType, FurnaceOptions $options) : self{
        $packet = new self();
        $packet->furnaceType = $furnaceType;
        $packet->options = $options;
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SET_PLAYER_FURNACE_OPTIONS_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeByte($this->furnaceType);
        $writer->writeVarInt($this->options->leftTab);
        $writer->writeBool($this->options->filtering);
        $writer->writeVarInt($this->options->layout);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->furnaceType = $reader->readByte();
        $this->options = new FurnaceOptions($reader->readVarInt(), $reader->readBool(), $reader->readVarInt());
    }
}
