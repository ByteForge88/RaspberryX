<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use raspberry\player\AudioContentPlaybackType;
use raspberry\player\OnlineMusicTrack;

use UnexpectedValueException;

class ClientboundPlayAudioContentPacket implements Packet{

    private ?OnlineMusicTrack $track;

    private AudioContentPlaybackType $playbackType;

    private PlaySoundPacket $sound;

    public function __construct(
        ?OnlineMusicTrack $track = null,
        AudioContentPlaybackType $playbackType = AudioContentPlaybackType::SOUND,
        PlaySoundPacket $sound = new PlaySoundPacket()
    ){
        $this->track = $track;
        $this->playbackType = $playbackType;
        $this->sound = $sound;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CLIENTBOUND_PLAY_AUDIO_CONTENT_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        if($this->track === null){
            throw new UnexpectedValueException("Audio playback requires a signed track");
        }

        $writer->writeString($this->track->sharedMetadata, OnlineMusicTrack::MAX_JWT_BYTES);
        $writer->writeString($this->track->playbackContent, OnlineMusicTrack::MAX_JWT_BYTES);
        $writer->writeString($this->playbackType->value);
        $this->sound->encodePayload($writer);
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException("ClientboundPlayAudioContentPacket is only sent by the server");
    }
}