<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

class SetDifficultyPacket implements Packet{

    public int $difficulty = 0;

    public static function create(int $difficulty) : self{
        $packet = new self();
        $packet->difficulty = $difficulty;
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SET_DIFFICULTY_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarInt($this->difficulty);
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException("SetDifficultyPacket is only sent by the server");
    }
}
