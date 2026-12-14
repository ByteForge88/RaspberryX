<?php

declare(strict_types=1);

namespace raspberry\entity;

use raspberry\entity\ai\Behavior;

class Villager extends Mob{

    public function getNetworkTypeId() : string{
        return EntityIds::VILLAGER_V2;
    }

    protected function getBaseWidth() : float{
        return 0.6;
    }

    protected function getBaseHeight() : float{
        return 1.9;
    }

    protected function getDefaultMaxHealth() : float{
        return 20.0;
    }

    protected function getDefaultMovementSpeed() : float{
        return 0.25;
    }

    public function getBehaviors() : array{
        return [
            Behavior::float(0),
            Behavior::panic(1, 1.25),
            Behavior::randomStroll(2, 1.0),
            Behavior::lookAtPlayer(3),
            Behavior::randomLookAround(4)
        ];
    }

    protected function getDrops(int $looting) : array{
        return [];
    }
}