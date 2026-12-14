<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

enum SimpleEventType : int{

    case UNINITIALIZED = 0;
    case ENABLE_COMMANDS = 1;
    case DISABLE_COMMANDS = 2;
    case UNLOCK_WORLD_TEMPLATE_SETTINGS = 3;

}