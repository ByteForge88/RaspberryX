<?php

declare(strict_types=1);

namespace raspberry\player;

use InvalidArgumentException;

use function strlen;

readonly class MusicPlaybackFailure{

    public const int MAX_DESCRIPTION_BYTES = 65536;

    public MusicPlaybackState $state;

    public string $description;

    public function __construct(MusicPlaybackState $state, string $description){
        $this->state = $state;
        $this->description = $description;

        if(strlen($description) > self::MAX_DESCRIPTION_BYTES){
            throw new InvalidArgumentException("Music playback failure description is too long");
        }
    }
}