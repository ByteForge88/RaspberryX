<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\entity\object\NPC;
use raspberry\player\Player;

class PlayerNpcDialogueResponseEvent extends PlayerEvent{

    private NPC $npc;

    private ?int $buttonIndex;

    public function __construct(Player $player, NPC $npc, ?int $buttonIndex){
        $this->npc = $npc;
        $this->buttonIndex = $buttonIndex;

        $this->player = $player;
    }

    public function getNpc() : NPC{
        return $this->npc;
    }

    public function getButtonIndex() : ?int{
        return $this->buttonIndex;
    }

    public function getButton() : ?string{
        return $this->buttonIndex === null ? null : ($this->npc->getButtons()[$this->buttonIndex] ?? null);
    }
}