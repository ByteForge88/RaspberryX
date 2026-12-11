<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\math\Vector3;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class PlaySoundPacket implements Packet{

    private static int $nextSoundHandle = 1;

    public string $soundName = "";

    public float $x = 0.0;
    public float $y = 0.0;
    public float $z = 0.0;

    public float $volume = 1.0;
    public float $pitch = 1.0;

    public int $loopCount = -1;
    public bool $bypassListenerRange = false;

    public ?int $soundHandle = null;
    public ?float $playbackPosition = null;
    public ?float $startDelay = null;
    public ?int $attachedActorRuntimeId = null;

    public static function create(string $soundName, Vector3 $position, float $volume = 1.0, float $pitch = 1.0) : self{
        $packet = new self;
        $packet->soundName = $soundName;
        $packet->x = $position->x;
        $packet->y = $position->y;
        $packet->z = $position->z;
        $packet->volume = $volume;
        $packet->pitch = $pitch;
        return $packet;
    }

    public static function allocateHandle() : int{
        return self::$nextSoundHandle++;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::PLAY_SOUND_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeString($this->soundName);
        $writer->writeVarInt((int) ($this->x * 8));
        $writer->writeVarInt((int) ($this->y * 8));
        $writer->writeVarInt((int) ($this->z * 8));
        $writer->writeFloat($this->volume);
        $writer->writeFloat($this->pitch);
        $writer->writeVarInt($this->loopCount);
        $writer->writeBool($this->bypassListenerRange);
        $writer->writeBool($this->soundHandle !== null);

        if($this->soundHandle !== null){
            $writer->writeLong($this->soundHandle);
        }

        $writer->writeBool($this->playbackPosition !== null);

        if($this->playbackPosition !== null){
            $writer->writeFloat($this->playbackPosition);
        }

        $writer->writeBool($this->startDelay !== null);

        if($this->startDelay !== null){
            $writer->writeFloat($this->startDelay);
        }

        $writer->writeBool($this->attachedActorRuntimeId !== null);

        if($this->attachedActorRuntimeId !== null){
            $writer->writeUnsignedVarLong($this->attachedActorRuntimeId);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->soundName = $reader->readString();
        $this->x = $reader->readVarInt() / 8;
        $this->y = $reader->readVarInt() / 8;
        $this->z = $reader->readVarInt() / 8;
        $this->volume = $reader->readFloat();
        $this->pitch = $reader->readFloat();
        $this->loopCount = $reader->readVarInt();
        $this->bypassListenerRange = $reader->readBool();
        $this->soundHandle = $reader->readBool() ? $reader->readLong() : null;
        $this->playbackPosition = $reader->readBool() ? $reader->readFloat() : null;
        $this->startDelay = $reader->readBool() ? $reader->readFloat() : null;
        $this->attachedActorRuntimeId = $reader->readBool() ? $reader->readUnsignedVarLong() : null;
    }
}
