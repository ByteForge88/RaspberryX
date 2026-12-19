<?php

declare(strict_types=1);

namespace raspberry\entity\projectile;

use raspberry\entity\EntityIds;
use raspberry\entity\Living;

use raspberry\network\mcpe\protocol\types\ParticleType;

use raspberry\player\Player;

class Snowball extends Throwable{

    public const float PLAYER_LAUNCH_OFFSET = 0.1;

    public function getNetworkTypeId() : string{
        return EntityIds::SNOWBALL;
    }

    public function getNetworkOffset() : float{
        return $this->age === 0 && $this->owner instanceof Player ? self::PLAYER_LAUNCH_OFFSET : 0.0;
    }

    protected function getImpactDamage(Living $target) : float{
        return $target->getNetworkTypeId() === EntityIds::BLAZE ? 3.0 : 0.0;
    }

    protected function getImpactParticleData() : int{
        return ParticleType::SNOWBALL_POOF + 1;
    }
}