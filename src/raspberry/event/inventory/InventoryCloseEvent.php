<?php

declare(strict_types=1);

namespace raspberry\event\inventory;

use raspberry\event\player\PlayerEvent;

use raspberry\network\mcpe\ContainerWindow;
use raspberry\network\mcpe\protocol\types\inventory\VirtualContainerCloseCause;

use raspberry\player\Player;

/**
 * A player's container screen closed.
 */
class InventoryCloseEvent extends PlayerEvent{

    private ContainerWindow $window;

    public function __construct(Player $player, ContainerWindow $window, private ?VirtualContainerCloseCause $virtualCause = null){
        $this->player = $player;
        $this->window = $window;
    }

    public function getWindow() : ContainerWindow{
        return $this->window;
    }

    public function getVirtualCause() : ?VirtualContainerCloseCause{
        return $this->virtualCause;
    }
}