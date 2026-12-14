<?php

declare(strict_types=1);

namespace raspberry\block\entity;

use raspberry\nbt\tag\StringTag;

use function strlen;

final readonly class CommandBlockSettings{

    public CommandBlockMode $mode;

    public bool $needsRedstone;

    public bool $conditional;

    public string $command;

    public string $name;

    public string $filteredName;

    public bool $trackOutput;

    public int $tickDelay;

    public bool $executeOnFirstTick;

    public function __construct(CommandBlockMode $mode = CommandBlockMode::IMPULSE, bool $needsRedstone = true,
        bool $conditional = false, string $command = "", string $name = "", string $filteredName = "", bool $trackOutput = true,
        int $tickDelay = 0, bool $executeOnFirstTick = false){
        $this->mode = $mode;
        $this->needsRedstone = $needsRedstone;
        $this->conditional = $conditional;
        $this->command = $command;
        $this->name = $name;
        $this->filteredName = $filteredName;
        $this->trackOutput = $trackOutput;
        $this->tickDelay = $tickDelay;
        $this->executeOnFirstTick = $executeOnFirstTick;
    }

    public function isValid() : bool{
        return $this->tickDelay >= 0 && $this->tickDelay <= 0x7fffffff && strlen($this->command) <= StringTag::MAX_LENGTH &&
            strlen($this->name) <= StringTag::MAX_LENGTH && strlen($this->filteredName) <= StringTag::MAX_LENGTH;
    }
}