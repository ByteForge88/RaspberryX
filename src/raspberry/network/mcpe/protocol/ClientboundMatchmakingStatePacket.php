<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use raspberry\player\MatchmakingState;
use raspberry\player\MatchmakingStateOptions;

use InvalidArgumentException;
use UnexpectedValueException;

use function strlen;

class ClientboundMatchmakingStatePacket implements Packet{

    public const int MAX_DESTINATION_BYTES = 100;

    public readonly MatchmakingState $state;

    public readonly string $destinationName;

    public readonly ?MatchmakingStateOptions $options;

    public function __construct(MatchmakingState $state = MatchmakingState::IDLE, string $destinationName = "", ?MatchmakingStateOptions $options = null){
        $this->state = $state;
        $this->destinationName = $destinationName;
        $this->options = $options;

        if(strlen($destinationName) > self::MAX_DESTINATION_BYTES){
            throw new InvalidArgumentException("Matchmaking destination name is too long");
        }
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CLIENTBOUND_MATCHMAKING_STATE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeByte($this->state->value);
        $writer->writeString($this->destinationName, self::MAX_DESTINATION_BYTES);

        $options = $this->options;
        $writer->writeBool($options !== null);

        if($options !== null){
            $writer->writeBool($options->triggeringPlayerName !== null);

            if($options->triggeringPlayerName !== null){
                $writer->writeString($options->triggeringPlayerName, MatchmakingStateOptions::MAX_PLAYER_NAME_BYTES);
            }

            $writer->writeBool($options->triggeredByLocalPlayer !== null);

            if($options->triggeredByLocalPlayer !== null){
                $writer->writeBool($options->triggeredByLocalPlayer);
            }
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException("ClientboundMatchmakingStatePacket is only sent by the server");
    }
}