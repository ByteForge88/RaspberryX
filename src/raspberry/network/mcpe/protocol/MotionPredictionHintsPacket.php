<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class MotionPredictionHintsPacket implements Packet{

    public function __construct(
        public int $actorRuntimeId = 0,
        public float $x = 0.0,
        public float $y = 0.0,
        public float $z = 0.0,
        public bool $onGround = false
    ){}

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