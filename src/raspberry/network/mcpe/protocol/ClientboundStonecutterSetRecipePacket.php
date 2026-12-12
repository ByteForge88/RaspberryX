<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class ClientboundStonecutterSetRecipePacket implements Packet{

    public function __construct(public int $playerUniqueId = 0, public int $containerId = 0, public int $recipeIndex = -1){}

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