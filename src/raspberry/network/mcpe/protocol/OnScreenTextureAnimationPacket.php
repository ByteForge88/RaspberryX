<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use InvalidArgumentException;

class OnScreenTextureAnimationPacket implements Packet{

    public int $effectId;

    public function __construct(int $effectId = 0){
        if($effectId < 0 || $effectId > 0xffffffff){
            throw new InvalidArgumentException("Screen animation effect ID must fit an unsigned 32-bit integer");
        }

        $this->effectId = $effectId;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::ON_SCREEN_TEXTURE_ANIMATION_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedInt($this->effectId);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->effectId = $reader->readUnsignedInt();
    }
}