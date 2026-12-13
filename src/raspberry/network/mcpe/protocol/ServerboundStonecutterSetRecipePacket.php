<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class ServerboundStonecutterSetRecipePacket implements Packet{

    public int $containerId;

    public int $recipeIndex;

    public function __construct(int $containerId = 0, int $recipeIndex = -1){
        $this->containerId = $containerId;
        $this->recipeIndex = $recipeIndex;
    }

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