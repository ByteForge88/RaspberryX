<?php

declare(strict_types=1);

namespace raspberry\player;

use InvalidArgumentException;

use function strlen;

readonly class MatchmakingStateOptions{

    public const int MAX_PLAYER_NAME_BYTES = 40;

    public ?string $triggeringPlayerName;

    public ?bool $triggeredByLocalPlayer;

    public function __construct(?string $triggeringPlayerName = null, ?bool $triggeredByLocalPlayer = null){
        $this->triggeringPlayerName = $triggeringPlayerName;
        $this->triggeredByLocalPlayer = $triggeredByLocalPlayer;

        if($triggeringPlayerName !== null && strlen($triggeringPlayerName) > self::MAX_PLAYER_NAME_BYTES){
            throw new InvalidArgumentException("Matchmaking triggering player name is too long");
        }
    }
}