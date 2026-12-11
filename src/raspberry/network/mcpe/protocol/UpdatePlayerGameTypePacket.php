<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class UpdatePlayerGameTypePacket implements Packet{

    public function __construct(public int $gameMode = 0, public int $actorUniqueId = 0, public int $tick = 0){}

    public static function getPacketId() : int{
        return ProtocolPacketIds::UPDATE_PLAYER_GAME_TYPE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeVarInt($this->gameMode);
        $writer->writeVarLong($this->actorUniqueId);
        $writer->writeUnsignedVarLong($this->tick);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->gameMode = $reader->readVarInt();
        $this->actorUniqueId = $reader->readVarLong();
        $this->tick = $reader->readUnsignedVarLong();
    }
}
