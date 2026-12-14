<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\block\entity\CommandBlockSettings;

use raspberry\event\Cancellable;
use raspberry\event\CancellableTrait;

use raspberry\player\Player;

use raspberry\world\Position;

class PlayerCommandBlockUpdateEvent extends PlayerEvent implements Cancellable{
    use CancellableTrait;

    private Position $position;

    private CommandBlockSettings $settings;

    public function __construct(Player $player, Position $position, CommandBlockSettings $settings){
        $this->player = $player;
        $this->position = $position;
        $this->settings = $settings;
    }

    public function getPosition() : Position{
        return $this->position;
    }

    public function getSettings() : CommandBlockSettings{
        return $this->settings;
    }

    public function setSettings(CommandBlockSettings $settings) : void{
        $this->settings = $settings;
    }
}