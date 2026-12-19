<?php

declare(strict_types=1);

namespace raspberry\entity\animal;

use raspberry\entity\EntityIds;

use raspberry\item\ItemIds;

class Cod extends AquaticMob{

    protected const ?string DROP = ItemIds::COD;

    public function getNetworkTypeId() : string{
        return EntityIds::COD;
    }

    protected function getBaseWidth() : float{
        return 0.5;
    }

    protected function getBaseHeight() : float{
        return 0.3;
    }

    protected function getDefaultMaxHealth() : float{
        return 3.0;
    }

    protected function getDefaultMovementSpeed() : float{
        return 0.10;
    }
}