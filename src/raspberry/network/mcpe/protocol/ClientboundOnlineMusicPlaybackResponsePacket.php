<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use raspberry\player\MusicPlaybackState;
use raspberry\player\OnlineMusicTrack;

use InvalidArgumentException;
use UnexpectedValueException;

class ClientboundOnlineMusicPlaybackResponsePacket implements Packet{

    public readonly int $requestId;

    public readonly MusicPlaybackState $state;

    public readonly ?OnlineMusicTrack $track;

    public function __construct(int $requestId = 0, MusicPlaybackState $state = MusicPlaybackState::NOT_FOUND, ?OnlineMusicTrack $track = null){
        $this->requestId = $requestId;
        $this->state = $state;
        $this->track = $track;

        if(($state === MusicPlaybackState::ONLINE) !== ($track !== null)){
            throw new InvalidArgumentException("Only online music playback uses a signed track");
        }
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CLIENTBOUND_ONLINE_MUSIC_PLAYBACK_RESPONSE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedInt($this->requestId);
        $writer->writeString($this->state->value);
        $writer->writeString($this->track?->sharedMetadata ?? "", OnlineMusicTrack::MAX_JWT_BYTES);
        $writer->writeString($this->track?->playbackContent ?? "", OnlineMusicTrack::MAX_JWT_BYTES);
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException("ClientboundOnlineMusicPlaybackResponsePacket is only sent by the server");
    }
}