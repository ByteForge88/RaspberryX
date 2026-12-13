<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\entity\Skin;

use raspberry\event\Cancellable;
use raspberry\event\CancellableTrait;

use raspberry\player\Player;

class PlayerSkinChangeEvent extends PlayerEvent implements Cancellable{

    use CancellableTrait;

    private Skin $oldSkin;
    private Skin $newSkin;

    public function __construct(Player $player, Skin $oldSkin, Skin $newSkin){
        $this->player = $player;
        $this->oldSkin = clone $oldSkin;
        $this->newSkin = clone $newSkin;
    }

    public function getOldSkin() : Skin{
        return clone $this->oldSkin;
    }

    public function getNewSkin() : Skin{
        return clone $this->newSkin;
    }

    public function setNewSkin(Skin $skin) : void{
        $skin->validate();
        $this->newSkin = clone $skin;
    }
}