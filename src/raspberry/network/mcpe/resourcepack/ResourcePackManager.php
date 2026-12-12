<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\resourcepack;

use function class_exists;

if(!class_exists(ResourcePackManager::class, false)){
    class_exists(ResourcePackRegistry::class);

}