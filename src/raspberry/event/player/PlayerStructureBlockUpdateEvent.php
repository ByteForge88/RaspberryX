<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\event\Cancellable;
use raspberry\event\CancellableTrait;

use raspberry\network\mcpe\protocol\StructureBlockUpdatePacket;

use raspberry\player\Player;

use raspberry\world\Position;

class PlayerStructureBlockUpdateEvent extends PlayerEvent implements Cancellable{
    use CancellableTrait;

    private Position $position;

    private StructureBlockUpdatePacket $request;

    public function __construct(Player $player, Position $position, StructureBlockUpdatePacket $request){
        $this->player = $player;
        $this->position = $position;
        $this->request = $request;
    }

    public function getPosition() : Position{
        return $this->position;
    }

    public function getRequest() : StructureBlockUpdatePacket{
        return $this->request;
    }
}