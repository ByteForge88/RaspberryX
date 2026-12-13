<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class PlayerToggleArmorVisibilityRequestPacket implements Packet{

    public bool $hideArmor;

    public function __construct(bool $hideArmor = false){
        $this->hideArmor = $hideArmor;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::PLAYER_TOGGLE_ARMOR_VISIBILITY_REQUEST_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeBool($this->hideArmor);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->hideArmor = $reader->readBool();
    }
}