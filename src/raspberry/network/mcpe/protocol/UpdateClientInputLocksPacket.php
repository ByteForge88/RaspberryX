<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class UpdateClientInputLocksPacket implements Packet{

    public const int NONE = 0;
    public const int CAMERA = 1 << 1;
    public const int MOVEMENT = 1 << 2;
    public const int LATERAL_MOVEMENT = 1 << 4;
    public const int SNEAK = 1 << 5;
    public const int JUMP = 1 << 6;
    public const int MOUNT = 1 << 7;
    public const int DISMOUNT = 1 << 8;
    public const int FORWARD = 1 << 9;
    public const int BACKWARD = 1 << 10;
    public const int LEFT = 1 << 11;
    public const int RIGHT = 1 << 12;

    public const int ALL = self::CAMERA | self::MOVEMENT | self::LATERAL_MOVEMENT | self::SNEAK | self::JUMP |
        self::MOUNT | self::DISMOUNT | self::FORWARD | self::BACKWARD | self::LEFT | self::RIGHT;

    public int $locks = self::NONE;

    public static function create(int $locks) : self{
        $packet = new self();
        $packet->locks = $locks;
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::UPDATE_CLIENT_INPUT_LOCKS_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarInt($this->locks);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->locks = $reader->readUnsignedVarInt();
    }
}
