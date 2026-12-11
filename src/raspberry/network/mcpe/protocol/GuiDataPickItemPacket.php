<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class GuiDataPickItemPacket implements Packet{

    public string $itemName = "";
    public string $itemEffects = "";
    public int $hotbarSlot = 0;

    public static function create(string $itemName, string $itemEffects, int $hotbarSlot) : self{
        $packet = new self();
        $packet->itemName = $itemName;
        $packet->itemEffects = $itemEffects;
        $packet->hotbarSlot = $hotbarSlot;
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::GUI_DATA_PICK_ITEM_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeString($this->itemName);
        $writer->writeString($this->itemEffects);
        $writer->writeInt($this->hotbarSlot);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->itemName = $reader->readString();
        $this->itemEffects = $reader->readString();
        $this->hotbarSlot = $reader->readInt();
    }
}
