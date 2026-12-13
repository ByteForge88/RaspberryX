<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class ClientboundStonecutterSetRecipePacket implements Packet{

    public int $playerUniqueId;

    public int $containerId;

    public int $recipeIndex;

    public function __construct(int $playerUniqueId = 0, int $containerId = 0, int $recipeIndex = -1){
        $this->playerUniqueId = $playerUniqueId;
        $this->containerId = $containerId;
        $this->recipeIndex = $recipeIndex;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CLIENTBOUND_STONECUTTER_SET_RECIPE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeVarLong($this->playerUniqueId);
        $writer->writeByte($this->containerId);
        $writer->writeVarInt($this->recipeIndex);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->playerUniqueId = $reader->readVarLong();
        $this->containerId = $reader->readByte();
        $this->recipeIndex = $reader->readVarInt();
    }
}