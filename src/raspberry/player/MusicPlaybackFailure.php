<?php

declare(strict_types=1);

namespace raspberry\player;

use InvalidArgumentException;

use function strlen;

readonly class MusicPlaybackFailure{

    public const int MAX_DESCRIPTION_BYTES = 65536;

    public function __construct(public MusicPlaybackState $state, public string $description){
        if(strlen($description) > self::MAX_DESCRIPTION_BYTES){
            throw new InvalidArgumentException("Music playback failure description is too long");
        }
    }
}