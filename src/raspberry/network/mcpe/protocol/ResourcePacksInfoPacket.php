<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\resourcepack\ResourcePack;

use UnexpectedValueException;

use function count;
use function str_repeat;

class ResourcePacksInfoPacket implements Packet{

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
        return ProtocolPacketIds::RESOURCE_PACKS_INFO_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeBool($this->required); //Packs required
        $writer->writeBool(false); //Has addons
        $writer->writeBool(false); //Has scripts
        $writer->writeBool(false); //Disable Vibrant Visuals

        $writer->writeBytes(str_repeat("\x00", 16));
        $writer->writeString("");

        $writer->writeUnsignedVarInt(count($this->packs));

        foreach($this->packs as $pack){
            $writer->writeUuid($pack->id);
            $writer->writeString($pack->version, 64);
            $writer->writeLong($pack->size);
            $writer->writeString(""); //Content key
            $writer->writeString(""); //Subpack name
            $writer->writeString($pack->id->toString()); //Content identity
            $writer->writeBool(false); //Has scripts
            $writer->writeBool(false); //Addon pack
            $writer->writeBool(false); //Ray tracing
            $writer->writeString(""); //CDN URL
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException("ResourcePacksInfoPacket is server-to-client only");
    }
}