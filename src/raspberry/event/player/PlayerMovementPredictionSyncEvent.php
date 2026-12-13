<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\entity\Entity;

use raspberry\network\mcpe\protocol\ClientMovementPredictionSyncPacket;

use raspberry\player\Player;

/**
 * The player reported client prediction data for themselves or a vehicle they control.
 */
class PlayerMovementPredictionSyncEvent extends PlayerEvent{

    private Entity $actor;
    private ClientMovementPredictionSyncPacket $report;

    public function __construct(Player $player, Entity $actor, ClientMovementPredictionSyncPacket $report){
        $this->player = $player;
        $this->actor = $actor;
        $this->report = clone $report;
    }

    public function getActor() : Entity{
        return $this->actor;
    }

    public function getReport() : ClientMovementPredictionSyncPacket{
        return clone $this->report;
    }
}