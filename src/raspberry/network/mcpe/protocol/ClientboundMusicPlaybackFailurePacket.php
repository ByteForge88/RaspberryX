<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use raspberry\player\MusicPlaybackFailure;

use InvalidArgumentException;
use UnexpectedValueException;

use function array_any;
use function count;

class ClientboundMusicPlaybackFailurePacket implements Packet{

    public const int MAX_FAILURES = 28;

    /**
     * @var list<MusicPlaybackFailure>
     */
    private array $failures;

    /**
     * @param list<MusicPlaybackFailure> $failures
     */
    public function __construct(array $failures = []){
        $this->failures = $failures;

        if(count($failures) > self::MAX_FAILURES || array_any($failures, static fn(mixed $failure) : bool => !$failure instanceof MusicPlaybackFailure)){
            throw new InvalidArgumentException("Invalid music playback failure list");
        }
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CLIENTBOUND_MUSIC_PLAYBACK_FAILURE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarInt(count($this->failures));

        foreach($this->failures as $failure){
            $writer->writeString($failure->state->value);
            $writer->writeString($failure->description, MusicPlaybackFailure::MAX_DESCRIPTION_BYTES);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException("ClientboundMusicPlaybackFailurePacket is only sent by the server");
    }
}