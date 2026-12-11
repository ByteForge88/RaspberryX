<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use InvalidArgumentException;
use UnexpectedValueException;

use function is_finite;

class ClientboundUpdateSoundDataPacket implements Packet{

    public const int STOP = 0;
    public const int SET_VOLUME = 1;
    public const int SET_PITCH = 2;
    public const int FADE = 3;
    public const int SEEK = 4;
    public const int PAUSE = 5;
    public const int RESUME = 6;

    public int $soundHandle = 0;
    public int $type = self::STOP;
    public float $value = 0.0;
    public float $targetVolume = 0.0;

    public static function create(int $soundHandle, int $type, float $value = 0.0, float $targetVolume = 0.0) : self{
        if($type < self::STOP || $type > self::RESUME || !is_finite($value) || $value < 0.0 ||
            !is_finite($targetVolume) || $targetVolume < 0.0){
            throw new InvalidArgumentException("Invalid sound update");
        }

        $packet = new self();
        $packet->soundHandle = $soundHandle;
        $packet->type = $type;
        $packet->value = $value;
        $packet->targetVolume = $targetVolume;
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CLIENTBOUND_UPDATE_SOUND_DATA_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeLong($this->soundHandle);
        $writer->writeUnsignedVarInt($this->type);
        $writer->writeByte($this->type);

        if($this->type >= self::SET_VOLUME && $this->type <= self::SEEK){
            $writer->writeFloat($this->value);
        }

        if($this->type === self::FADE){
            $writer->writeFloat($this->targetVolume);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->soundHandle = $reader->readLong();
        $index = $reader->readUnsignedVarInt();
        $this->type = $reader->readByte();

        if($index !== $this->type || $this->type > self::RESUME){
            throw new UnexpectedValueException("Invalid sound update type");
        }

        $this->value = $this->type >= self::SET_VOLUME && $this->type <= self::SEEK ? $reader->readFloat() : 0.0;
        $this->targetVolume = $this->type === self::FADE ? $reader->readFloat() : 0.0;
    }
}
