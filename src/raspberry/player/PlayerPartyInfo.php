<?php

declare(strict_types=1);

namespace raspberry\player;

final readonly class PlayerPartyInfo{

    public const int MAX_ID_BYTES = 49;

    public string $id;

    public bool $leader;

    public function __construct(string $id, bool $leader){
        $this->id = $id;
        $this->leader = $leader;
    }
}