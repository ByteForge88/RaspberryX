<?php

declare(strict_types=1);

namespace raspberry\event\inventory;

use raspberry\event\player\PlayerEvent;

use raspberry\player\Player;

/**
 * The player's cursor drag started or ended. Item moves are handled by InventoryTransactionEvent.
 */
class InventoryCursorDragEvent extends PlayerEvent{

    public function __construct(Player $player, private bool $dragging){
        $this->player = $player;
    }

    public function isDragging() : bool{
        return $this->dragging;
    }
}