<?php

declare(strict_types=1);

namespace raspberry\block\entity;

use raspberry\block\BlockIds;

enum CommandBlockMode : int{

    case IMPULSE = 0;
    case REPEATING = 1;
    case CHAIN = 2;

    public static function fromBlockName(string $name) : ?self{
        return match($name){
            BlockIds::COMMAND_BLOCK => self::IMPULSE,
            BlockIds::REPEATING_COMMAND_BLOCK => self::REPEATING,
            BlockIds::CHAIN_COMMAND_BLOCK => self::CHAIN,
            default => null
        };
    }

    public function getBlockName() : string{
        return match($this){
            self::IMPULSE => BlockIds::COMMAND_BLOCK,
            self::REPEATING => BlockIds::REPEATING_COMMAND_BLOCK,
            self::CHAIN => BlockIds::CHAIN_COMMAND_BLOCK
        };
    }

}