<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\entity\object\Npc;
use raspberry\player\Player;

class PlayerNpcDialogueResponseEvent extends PlayerEvent{

    private Npc $npc;

    private ?int $buttonIndex;

    public function __construct(Player $player, Npc $npc, ?int $buttonIndex){
        $this->npc = $npc;
        $this->buttonIndex = $buttonIndex;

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