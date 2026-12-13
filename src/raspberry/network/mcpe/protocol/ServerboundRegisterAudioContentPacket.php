<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\protocol\types\AudioContentRegistration;

use raspberry\player\OnlineMusicTrack;

use UnexpectedValueException;

use function count;

class ServerboundRegisterAudioContentPacket implements Packet{

    public const int MAX_REGISTRATIONS = 64;

    /**
     * @var list<AudioContentRegistration>
     */
    public array $registrations;

    /**
     * @param list<AudioContentRegistration> $registrations
     */
    public function __construct(array $registrations = []){
        $this->registrations = $registrations;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SERVERBOUND_REGISTER_AUDIO_CONTENT_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $count = count($this->registrations);

        if($count > self::MAX_REGISTRATIONS){
            throw new UnexpectedValueException("Too many audio content registrations");
        }

        $writer->writeUnsignedVarInt($count);

        foreach($this->registrations as $registration){
            $writer->writeString($registration->contentId, AudioContentRegistration::MAX_CONTENT_ID_BYTES);
            $writer->writeString($registration->sharedMetadata, OnlineMusicTrack::MAX_JWT_BYTES);
            $writer->writeString($registration->serverContent, OnlineMusicTrack::MAX_JWT_BYTES);
            $writer->writeString($registration->playbackContent, OnlineMusicTrack::MAX_JWT_BYTES);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $count = $reader->readUnsignedVarInt();

        if($count > self::MAX_REGISTRATIONS){
            throw new UnexpectedValueException("Too many audio content registrations");
        }

        $this->registrations = [];

        for($i = 0; $i < $count; ++$i){
            $this->registrations[] = new AudioContentRegistration(
                $reader->readString(AudioContentRegistration::MAX_CONTENT_ID_BYTES),
                $reader->readString(OnlineMusicTrack::MAX_JWT_BYTES),
                $reader->readString(OnlineMusicTrack::MAX_JWT_BYTES),
                $reader->readString(OnlineMusicTrack::MAX_JWT_BYTES)
            );
        }
    }
}