<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class MotionPredictionHintsPacket implements Packet{

    public int $actorRuntimeId;

    public float $x;

    public float $y;

    public float $z;

    public bool $onGround;

    public function __construct(int $actorRuntimeId = 0, float $x = 0.0, float $y = 0.0, float $z = 0.0, bool $onGround = false){
        $this->actorRuntimeId = $actorRuntimeId;
        $this->x = $x;
        $this->y = $y;
        $this->z = $z;
        $this->onGround = $onGround;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::MOTION_PREDICTION_HINTS_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarLong($this->actorRuntimeId);
        $writer->writeFloat($this->x);
        $writer->writeFloat($this->y);
        $writer->writeFloat($this->z);
        $writer->writeBool($this->onGround);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->actorRuntimeId = $reader->readUnsignedVarLong();
        $this->x = $reader->readFloat();
        $this->y = $reader->readFloat();
        $this->z = $reader->readFloat();
        $this->onGround = $reader->readBool();
    }
}