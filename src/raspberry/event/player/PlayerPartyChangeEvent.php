<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\player\Player;
use raspberry\player\PlayerPartyInfo;

class PlayerPartyChangeEvent extends PlayerEvent{

    private ?PlayerPartyInfo $oldParty;

    private ?PlayerPartyInfo $newParty;

    public function __construct(Player $player, ?PlayerPartyInfo $oldParty, ?PlayerPartyInfo $newParty){
        $this->player = $player;
        $this->oldParty = $oldParty;
        $this->newParty = $newParty;
    }

    public function getOldParty() : ?PlayerPartyInfo{
        return $this->oldParty;
    }

    public function getNewParty() : ?PlayerPartyInfo{
        return $this->newParty;
    }
}