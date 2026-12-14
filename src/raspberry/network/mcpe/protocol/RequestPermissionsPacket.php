<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use raspberry\network\mcpe\protocol\types\BedrockPermissionLevel;

use UnexpectedValueException;

class RequestPermissionsPacket implements Packet{

    public int $targetUniqueId;

    public BedrockPermissionLevel $level;

    public int $customPermissions;

    public function __construct(int $targetUniqueId = 0, BedrockPermissionLevel $level = BedrockPermissionLevel::MEMBER, int $customPermissions = 0){
        $this->targetUniqueId = $targetUniqueId;
        $this->level = $level;
        $this->customPermissions = $customPermissions;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::REQUEST_PERMISSIONS_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeLong($this->targetUniqueId);
        $writer->writeVarInt($this->level->value);
        $writer->writeUnsignedShort($this->customPermissions);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->targetUniqueId = $reader->readLong();
        $this->level = BedrockPermissionLevel::tryFrom($reader->readVarInt()) ?? throw new UnexpectedValueException("Invalid Bedrock permission level");
        $this->customPermissions = $reader->readUnsignedShort();
    }
}