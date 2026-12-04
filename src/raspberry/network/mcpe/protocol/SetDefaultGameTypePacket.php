<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

class SetDefaultGameTypePacket implements Packet{

    public int $gameMode = 0;

    public static function create(int $gameMode) : self{
        $packet = new self();
        $packet->gameMode = $gameMode;
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SET_DEFAULT_GAME_TYPE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeVarInt($this->gameMode);
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException("SetDefaultGameTypePacket is only sent by the server");
    }
}
