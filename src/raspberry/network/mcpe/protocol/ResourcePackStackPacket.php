<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

class ResourcePackStackPacket implements Packet{

    public const int EDITOR_PACK_NONE = 0;
    public const int EDITOR_PACK_CORE = 1;
    public const int EDITOR_PACK_ANNOTATION = 2;

    public int $editorPackTypes = self::EDITOR_PACK_NONE;

    //TODO: custom resource packs
    public string $baseGameVersion = ProtocolInfo::MINECRAFT_VERSION_NETWORK;

    public static function getPacketId() : int{
        return ProtocolPacketIds::RESOURCE_PACK_STACK_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeBool(false); //Packs required

        //empty resource-pack stack
        $writer->writeUnsignedVarInt(0);

        $writer->writeString($this->baseGameVersion, 64);

        $writer->writeUnsignedInt(0);
        $writer->writeBool(false); //Experiments previously toggled

        $writer->writeByte($this->editorPackTypes);
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException(
            "ResourcePackStackPacket is server-to-client only"
        );
    }
}