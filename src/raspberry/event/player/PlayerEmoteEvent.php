<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\event\Cancellable;
use raspberry\event\CancellableTrait;

use raspberry\player\Player;

class PlayerEmoteEvent extends PlayerEvent implements Cancellable{
    use CancellableTrait;

    public function __construct(Player $player, private string $emoteId){
        $this->player = $player;
    }

    public function getEmoteId() : string{
        return $this->emoteId;
    }
}
