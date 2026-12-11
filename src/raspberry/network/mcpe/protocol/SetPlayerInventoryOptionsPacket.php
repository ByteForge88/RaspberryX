<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\inventory\InventoryOptions;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class SetPlayerInventoryOptionsPacket implements Packet{

    public InventoryOptions $options;

    public static function create(InventoryOptions $options) : self{
        $packet = new self();
        $packet->options = $options;
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SET_PLAYER_INVENTORY_OPTIONS_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeVarInt($this->options->leftTab);
        $writer->writeVarInt($this->options->rightTab);
        $writer->writeBool($this->options->filtering);
        $writer->writeVarInt($this->options->inventoryLayout);
        $writer->writeVarInt($this->options->craftingLayout);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->options = new InventoryOptions($reader->readVarInt(), $reader->readVarInt(), $reader->readBool(),
            $reader->readVarInt(), $reader->readVarInt());
    }
}
