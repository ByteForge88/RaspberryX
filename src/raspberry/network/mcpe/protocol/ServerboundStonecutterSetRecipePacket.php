<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class ServerboundStonecutterSetRecipePacket implements Packet{

    public function __construct(public int $containerId = 0, public int $recipeIndex = -1){}

    public static function getPacketId() : int{
        return ProtocolPacketIds::SERVERBOUND_STONECUTTER_SET_RECIPE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeByte($this->containerId);
        $writer->writeVarInt($this->recipeIndex);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->containerId = $reader->readByte();
        $this->recipeIndex = $reader->readVarInt();
    }
}