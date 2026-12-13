<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\player\Player;

class PlayerScriptMessageEvent extends PlayerEvent{

    private string $identifier;
    private string $message;

    public function __construct(Player $player, string $identifier, string $message){
        $this->player = $player;
        $this->identifier = $identifier;
        $this->message = $message;
    }

    public function getIdentifier() : string{
        return $this->identifier;
    }

    public function getMessage() : string{
        return $this->message;
    }
}