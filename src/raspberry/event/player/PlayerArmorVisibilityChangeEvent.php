<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\event\Cancellable;
use raspberry\event\CancellableTrait;
use raspberry\player\Player;

class PlayerArmorVisibilityChangeEvent extends PlayerEvent implements Cancellable{
    use CancellableTrait;

    private bool $visible;

    public function __construct(Player $player, bool $visible){
        $this->player = $player;
        $this->visible = $visible;
    }

    public function isVisible() : bool{
        return $this->visible;
    }
}