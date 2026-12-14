<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\entity\Entity;
use raspberry\entity\Rideable;

use raspberry\event\Cancellable;
use raspberry\event\CancellableTrait;

use raspberry\inventory\MountInventory;

use raspberry\player\Player;

class PlayerMountInventoryRequestEvent extends PlayerEvent implements Cancellable{
    use CancellableTrait;

    private Entity&Rideable $mount;

    private ?MountInventory $inventory = null;

    public function __construct(Player $player, Entity&Rideable $mount){
        $this->player = $player;
        $this->mount = $mount;
    }

    public function getMount() : Entity&Rideable{
        return $this->mount;
    }

    public function getInventory() : ?MountInventory{
        return $this->inventory;
    }

    public function setInventory(MountInventory $inventory) : void{
        $this->inventory = $inventory;
    }
}