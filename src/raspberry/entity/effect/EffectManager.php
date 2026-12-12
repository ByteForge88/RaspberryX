<?php

declare(strict_types=1);

namespace raspberry\entity\effect;

use function class_exists;

if(!class_exists(EffectManager::class, false)){
    class_exists(EffectCollection::class);

}