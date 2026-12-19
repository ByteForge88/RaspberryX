<?php

declare(strict_types=1);

namespace raspberry\entity\animal;

use raspberry\entity\EntityIds;

use raspberry\entity\ai\Behavior;

use raspberry\math\Vector3;

use raspberry\world\World;
use raspberry\world\biome\BiomeTags;

class Frog extends AquaticMob{

    protected const int MAX_VARIANT = 2;
    protected const ?int DRY_LIMIT = null;

    public function __construct(World $world, Vector3 $position, float $yaw = 0.0){
        $biome = $world->getBiome($position->getFloorX(), $position->getFloorY(), $position->getFloorZ());
        $this->variant = match(true){
            $biome->hasTag(BiomeTags::SPAWNS_COLD_VARIANT_FROGS) => 1,
            $biome->hasTag(BiomeTags::SPAWNS_WARM_VARIANT_FROGS) => 2,
            default => 0
        };

        parent::__construct($world, $position, $yaw);
    }

    public function getNetworkTypeId() : string{
        return EntityIds::FROG;
    }

    protected function getBaseWidth() : float{
        return 0.5;
    }

    protected function getBaseHeight() : float{
        return 0.55;
    }

    protected function getDefaultMaxHealth() : float{
        return 10.0;
    }

    protected function getDefaultMovementSpeed() : float{
        return 0.10;
    }

    public function getBehaviors() : array{
        return [...parent::getBehaviors(), Behavior::randomStroll(5, 0.6)];
    }
}