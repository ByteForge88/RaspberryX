<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class AwardAchievementPacket implements Packet{

    public int $achievementId = 0;

    public static function create(int $achievementId) : self{
        $packet = new self();
        $packet->achievementId = $achievementId;
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::AWARD_ACHIEVEMENT_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeInt($this->achievementId);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->achievementId = $reader->readInt();
    }
}
