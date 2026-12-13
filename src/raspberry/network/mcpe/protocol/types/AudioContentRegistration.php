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

    public string $contentId;

    public string $sharedMetadata;

    public string $serverContent;

    public string $playbackContent;

    public function __construct(
        string $contentId,
        #[SensitiveParameter] string $sharedMetadata,
        #[SensitiveParameter] string $serverContent,
        #[SensitiveParameter] string $playbackContent
    ){
        $this->contentId = $contentId;
        $this->sharedMetadata = $sharedMetadata;
        $this->serverContent = $serverContent;
        $this->playbackContent = $playbackContent;

        self::validateContentId($contentId);
    }

    public static function validateContentId(string $contentId) : void{
        if($contentId === "" || strlen($contentId) > self::MAX_CONTENT_ID_BYTES){
            throw new InvalidArgumentException("Audio content ID must be between 1 and 36 bytes");
        }
    }
}