<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class NpcRequestPacket implements Packet{

    public const int EXECUTE_ACTION = 1;
    public const int EXECUTE_CLOSING_COMMANDS = 2;

    public int $npcRuntimeId;

    public int $requestType;

    public string $actions;

    public int $actionIndex;

    public string $sceneName;

    public function __construct(int $npcRuntimeId = 0, int $requestType = 0, string $actions = "", int $actionIndex = 0, string $sceneName = ""){
        $this->npcRuntimeId = $npcRuntimeId;
        $this->requestType = $requestType;
        $this->actions = $actions;
        $this->actionIndex = $actionIndex;
        $this->sceneName = $sceneName;
    }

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