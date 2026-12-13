<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\resourcepack\ResourcePack;

use UnexpectedValueException;

use function count;

class ResourcePackStackPacket implements Packet{

    public const int EDITOR_PACK_NONE = 0;
    public const int EDITOR_PACK_CORE = 1;
    public const int EDITOR_PACK_ANNOTATION = 2;

    public int $editorPackTypes = self::EDITOR_PACK_NONE;

    public string $baseGameVersion = ProtocolInfo::MINECRAFT_VERSION_NETWORK;

    /**
     * @var array<string, ResourcePack>
     */
    public array $packs;

    public bool $required;

    /**
     * @param array<string, ResourcePack> $packs
     */
    public function __construct(array $packs = [], bool $required = false){
        $this->packs = $packs;
        $this->required = $required;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::RESOURCE_PACK_STACK_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeBool($this->required);
        $writer->writeUnsignedVarInt(count($this->packs));

        foreach($this->packs as $pack){
            $writer->writeString($pack->id->toString());
            $writer->writeString($pack->version, 64);
            $writer->writeString(""); //Subpack name
        }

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