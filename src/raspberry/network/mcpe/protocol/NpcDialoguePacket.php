<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class NpcDialoguePacket implements Packet{

    public const int OPEN = 0;
    public const int CLOSE = 1;

    public function __construct(
        public int $npcUniqueId = 0,
        public int $action = self::OPEN,
        public string $dialogue = "",
        public string $sceneName = "",
        public string $npcName = "",
        public string $actions = ""
    ){}

    public static function getPacketId() : int{
        return ProtocolPacketIds::NPC_DIALOGUE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeLong($this->npcUniqueId);
        $writer->writeVarInt($this->action);
        $writer->writeString($this->dialogue);
        $writer->writeString($this->sceneName);
        $writer->writeString($this->npcName);
        $writer->writeString($this->actions);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->npcUniqueId = $reader->readLong();
        $this->action = $reader->readVarInt();
        $this->dialogue = $reader->readString();
        $this->sceneName = $reader->readString();
        $this->npcName = $reader->readString();
        $this->actions = $reader->readString();
    }
}