<?php

declare(strict_types=1);

namespace raspberry\player;

use InvalidArgumentException;

use function preg_match;
use function strlen;

readonly class OnlineMusicTrack{

    public const int MAX_JWT_BYTES = 32768;

    public string $sharedMetadata;

    public string $playbackContent;

    /**
     * Takes compact JWTs issued by the audio service for this playback.
     */
    public function __construct(string $sharedMetadata, string $playbackContent){
        $this->sharedMetadata = $sharedMetadata;
        $this->playbackContent = $playbackContent;

        foreach([$sharedMetadata, $playbackContent] as $jwt){
            if(strlen($jwt) > self::MAX_JWT_BYTES || preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/D', $jwt) !== 1){
                throw new InvalidArgumentException("Online music requires compact signed audio tokens");
            }
        }
    }
}