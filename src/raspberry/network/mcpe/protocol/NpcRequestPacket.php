<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class NpcRequestPacket implements Packet{

    public const int EXECUTE_ACTION = 1;
    public const int EXECUTE_CLOSING_COMMANDS = 2;

    public function __construct(
        public int $npcRuntimeId = 0,
        public int $requestType = 0,
        public string $actions = "",
        public int $actionIndex = 0,
        public string $sceneName = ""
    ){}

    public static function getPacketId() : int{
        return ProtocolPacketIds::NPC_REQUEST_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarLong($this->npcRuntimeId);
        $writer->writeByte($this->requestType);
        $writer->writeString($this->actions);
        $writer->writeByte($this->actionIndex);
        $writer->writeString($this->sceneName);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->npcRuntimeId = $reader->readUnsignedVarLong();
        $this->requestType = $reader->readByte();
        $this->actions = $reader->readString();
        $this->actionIndex = $reader->readByte();
        $this->sceneName = $reader->readString();
    }
}