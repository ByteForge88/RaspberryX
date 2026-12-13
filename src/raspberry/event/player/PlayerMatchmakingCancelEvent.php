<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\event\Cancellable;
use raspberry\event\CancellableTrait;

use raspberry\player\Player;

class PlayerMatchmakingCancelEvent extends PlayerEvent implements Cancellable{
    use CancellableTrait;

    private string $destinationName;

    public function __construct(Player $player, string $destinationName){
        $this->destinationName = $destinationName;

        $this->player = $player;
    }

    public function getDestinationName() : string{
        return $this->destinationName;
    }
}