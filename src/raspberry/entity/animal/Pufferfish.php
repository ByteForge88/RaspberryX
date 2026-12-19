<?php

declare(strict_types=1);

namespace raspberry\entity\animal;

use raspberry\entity\EntityIds;

use raspberry\item\ItemIds;

class Pufferfish extends AquaticMob{

    protected const ?string DROP = ItemIds::PUFFERFISH;
    protected const int MAX_VARIANT = 2;

    private const array PUFF_DEFINITIONS = ["minecraft:normal_puff", "minecraft:half_puff_primary", "minecraft:full_puff"];

    public function getNetworkTypeId() : string{
        return EntityIds::PUFFERFISH;
    }

    protected function getBaseWidth() : float{
        return 0.8;
    }

    protected function getBaseHeight() : float{
        return 0.8;
    }

    protected function getDefaultMaxHealth() : float{
        return 3.0;
    }

    protected function getDefaultMovementSpeed() : float{
        return 0.13;
    }

    public function getScale() : float{
        return 1.2;
    }

    public function getBucketDefinitions() : array{
        return [EntityIds::PUFFERFISH, self::PUFF_DEFINITIONS[$this->variant]];
    }
}