<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

class ServerboundRequestOnlineMusicPlaybackPacket implements Packet{

    public const int MAX_SOUND_EVENT_BYTES = 256;

    public int $requestId;

    public string $soundEventName;

    public function __construct(int $requestId = 0, string $soundEventName = ""){
        $this->requestId = $requestId;
        $this->soundEventName = $soundEventName;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SERVERBOUND_REQUEST_ONLINE_MUSIC_PLAYBACK_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedInt($this->requestId);
        $writer->writeString($this->soundEventName, self::MAX_SOUND_EVENT_BYTES);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->requestId = $reader->readUnsignedInt();
        $this->soundEventName = $reader->readString(self::MAX_SOUND_EVENT_BYTES);

        if($this->soundEventName === ""){
            throw new UnexpectedValueException("Online music request has no sound event");
        }
    }
}