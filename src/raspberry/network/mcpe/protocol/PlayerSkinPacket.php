<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\entity\Skin;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\serializer\SkinSerializer;

use raspberry\utils\UUID;

use LogicException;

class PlayerSkinPacket implements Packet{

    public ?UUID $uuid;
    public ?Skin $skin;
    public string $newSkinName;
    public string $oldSkinName;

    public function __construct(?UUID $uuid = null, ?Skin $skin = null, string $newSkinName = "", string $oldSkinName = ""){
        $this->uuid = $uuid;
        $this->skin = $skin;
        $this->newSkinName = $newSkinName;
        $this->oldSkinName = $oldSkinName;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::PLAYER_SKIN_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUuid($this->uuid ?? throw new LogicException("Player skin packet needs a UUID"));
        SkinSerializer::write($writer, $this->skin ?? throw new LogicException("Player skin packet needs a skin"));
        $writer->writeString($this->newSkinName);
        $writer->writeString($this->oldSkinName);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->uuid = $reader->readUuid();
        $this->skin = SkinSerializer::read($reader);
        $this->newSkinName = $reader->readString();
        $this->oldSkinName = $reader->readString();
    }
}