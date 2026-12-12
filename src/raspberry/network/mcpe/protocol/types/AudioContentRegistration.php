<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

use InvalidArgumentException;
use SensitiveParameter;

use function strlen;

/**
 * Unverified audio content submitted by a client.
 */
readonly class AudioContentRegistration{

    public const int MAX_CONTENT_ID_BYTES = 36;

    public function __construct(
        public string $contentId,
        #[SensitiveParameter] public string $sharedMetadata,
        #[SensitiveParameter] public string $serverContent,
        #[SensitiveParameter] public string $playbackContent
    ){
        self::validateContentId($contentId);
    }

    public static function validateContentId(string $contentId) : void{
        if($contentId === "" || strlen($contentId) > self::MAX_CONTENT_ID_BYTES){
            throw new InvalidArgumentException("Audio content ID must be between 1 and 36 bytes");
        }
    }
}