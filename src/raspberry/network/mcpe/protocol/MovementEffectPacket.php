<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\protocol\types\MovementEffectType;

use UnexpectedValueException;

class MovementEffectPacket implements Packet{

    public int $actorRuntimeId;

    public MovementEffectType $effect;

    public int $duration;

    public int $tick;

    public function __construct(int $actorRuntimeId = 0, MovementEffectType $effect = MovementEffectType::GLIDE_BOOST, int $duration = 0, int $tick = 0){
        $this->actorRuntimeId = $actorRuntimeId;
        $this->effect = $effect;
        $this->duration = $duration;
        $this->tick = $tick;
    }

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