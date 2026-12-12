<?php

declare(strict_types=1);

namespace raspberry\form;

use function class_exists;

if(!class_exists(FormManager::class, false)){
    class_exists(FormSession::class);

}