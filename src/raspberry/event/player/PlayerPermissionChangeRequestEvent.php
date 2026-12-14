<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\event\Cancellable;
use raspberry\event\CancellableTrait;

use raspberry\network\mcpe\protocol\types\BedrockPermissionLevel;

use raspberry\player\Player;

class PlayerPermissionChangeRequestEvent extends PlayerEvent implements Cancellable{
    use CancellableTrait;

    private Player $target;

    private BedrockPermissionLevel $requestedLevel;

    private int $customPermissions;

    public function __construct(Player $player, Player $target, BedrockPermissionLevel $requestedLevel, int $customPermissions){
        $this->player = $player;
        $this->target = $target;
        $this->requestedLevel = $requestedLevel;
        $this->customPermissions = $customPermissions;
    }

    public function getTarget() : Player{
        return $this->target;
    }

    public function getRequestedLevel() : BedrockPermissionLevel{
        return $this->requestedLevel;
    }

    public function getCustomPermissions() : int{
        return $this->customPermissions;
    }
}