<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class CameraShakePacket implements Packet{

    public const int POSITIONAL = 0;
    public const int ROTATIONAL = 1;

    public const int ADD = 0;
    public const int STOP = 1;

    public float $intensity = 0.0;
    public float $duration = 0.0;
    public int $type = self::POSITIONAL;
    public int $action = self::ADD;

    public static function create(int $action, float $intensity = 0.0, float $duration = 0.0, int $type = self::POSITIONAL) : self{
        $packet = new self;
        $packet->action = $action;
        $packet->intensity = $intensity;
        $packet->duration = $duration;
        $packet->type = $type;
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CAMERA_SHAKE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeFloat($this->intensity);
        $writer->writeFloat($this->duration);
        $writer->writeByte($this->type);
        $writer->writeByte($this->action);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->intensity = $reader->readFloat();
        $this->duration = $reader->readFloat();
        $this->type = $reader->readByte();
        $this->action = $reader->readByte();
    }
}
