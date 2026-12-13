<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class MoveActorDeltaPacket implements Packet{

    private const float ANGLE_SCALE = 360 / 256;

    public int $actorRuntimeId;
    public ?float $x = null;
    public ?float $y = null;
    public ?float $z = null;
    public ?float $pitch = null;
    public ?float $yaw = null;
    public ?float $headYaw = null;
    public bool $onGround = false;
    public bool $forceMove = false;
    public bool $forceMoveLocalEntity = false;
    public bool $forceCompletion = false;
    public int $ticks;

    public function __construct(int $actorRuntimeId = 0, int $ticks = 0){
        $this->actorRuntimeId = $actorRuntimeId;
        $this->ticks = $ticks;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::MOVE_ACTOR_DELTA_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarLong($this->actorRuntimeId);

        foreach([$this->x, $this->y, $this->z] as $coordinate){
            $writer->writeBool($coordinate !== null);
            if($coordinate !== null){
                $writer->writeFloat($coordinate);
            }
        }

        foreach([$this->pitch, $this->yaw, $this->headYaw] as $angle){
            $writer->writeBool($angle !== null);
            if($angle !== null){
                $writer->writeByte(((int) (fmod($angle, 360) / self::ANGLE_SCALE)) & 0xff);
            }
        }

        $writer->writeBool($this->onGround);
        $writer->writeBool($this->forceMove);
        $writer->writeBool($this->forceMoveLocalEntity);
        $writer->writeBool($this->forceCompletion);
        $writer->writeUnsignedVarLong($this->ticks);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->actorRuntimeId = $reader->readUnsignedVarLong();
        $this->x = $reader->readBool() ? $reader->readFloat() : null;
        $this->y = $reader->readBool() ? $reader->readFloat() : null;
        $this->z = $reader->readBool() ? $reader->readFloat() : null;
        $this->pitch = $reader->readBool() ? $reader->readByte() * self::ANGLE_SCALE : null;
        $this->yaw = $reader->readBool() ? $reader->readByte() * self::ANGLE_SCALE : null;
        $this->headYaw = $reader->readBool() ? $reader->readByte() * self::ANGLE_SCALE : null;
        $this->onGround = $reader->readBool();
        $this->forceMove = $reader->readBool();
        $this->forceMoveLocalEntity = $reader->readBool();
        $this->forceCompletion = $reader->readBool();
        $this->ticks = $reader->readUnsignedVarLong();
    }
}