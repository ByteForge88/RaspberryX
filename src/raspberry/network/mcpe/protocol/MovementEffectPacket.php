<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\protocol\types\MovementEffectType;

use UnexpectedValueException;

class MovementEffectPacket implements Packet{

    public function __construct(
        public int $actorRuntimeId = 0,
        public MovementEffectType $effect = MovementEffectType::GLIDE_BOOST,
        public int $duration = 0,
        public int $tick = 0
    ){}

    public static function getPacketId() : int{
        return ProtocolPacketIds::MOVEMENT_EFFECT_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarLong($this->actorRuntimeId);
        $writer->writeVarInt($this->effect->value);
        $writer->writeVarInt($this->duration);
        $writer->writeUnsignedVarLong($this->tick);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->actorRuntimeId = $reader->readUnsignedVarLong();
        $this->effect = MovementEffectType::tryFrom($reader->readVarInt()) ?? throw new UnexpectedValueException("Unknown movement effect");
        $this->duration = $reader->readVarInt();
        $this->tick = $reader->readUnsignedVarLong();
    }
}