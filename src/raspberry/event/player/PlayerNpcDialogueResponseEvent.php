<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\entity\object\Npc;
use raspberry\player\Player;

class PlayerNpcDialogueResponseEvent extends PlayerEvent{

    public function __construct(Player $player, private Npc $npc, private ?int $buttonIndex){
        $this->player = $player;
    }

    public function getNpc() : Npc{
        return $this->npc;
    }

    public function getButtonIndex() : ?int{
        return $this->buttonIndex;
    }

    public function getButton() : ?string{
        return $this->buttonIndex === null ? null : ($this->npc->getButtons()[$this->buttonIndex] ?? null);
    }
}