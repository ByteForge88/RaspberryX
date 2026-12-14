<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\player\Player;

class PlayerCommandToggleRequestEvent extends PlayerEvent{

    private bool $requestedEnabled;

    private bool $allowed = false;

    public function __construct(Player $player, bool $requestedEnabled){
        $this->player = $player;
        $this->requestedEnabled = $requestedEnabled;
    }

    public function getRequestedEnabled() : bool{
        return $this->requestedEnabled;
    }

    public function isAllowed() : bool{
        return $this->allowed;
    }

    public function setAllowed(bool $allowed) : void{
        $this->allowed = $allowed;
    }
}