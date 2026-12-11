<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class ClientboundControlSchemeSetPacket implements Packet{

    public const int LOCKED_PLAYER_RELATIVE_STRAFE = 0;
    public const int CAMERA_RELATIVE = 1;
    public const int CAMERA_RELATIVE_STRAFE = 2;
    public const int PLAYER_RELATIVE = 3;
    public const int PLAYER_RELATIVE_STRAFE = 4;

    public int $scheme = self::LOCKED_PLAYER_RELATIVE_STRAFE;

    public static function create(int $scheme) : self{
        $packet = new self();
        $packet->scheme = $scheme;
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CLIENTBOUND_CONTROL_SCHEME_SET_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeByte($this->scheme);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->scheme = $reader->readByte();
    }
}
