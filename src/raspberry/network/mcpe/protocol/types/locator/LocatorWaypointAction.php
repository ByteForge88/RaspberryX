<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types\locator;

enum LocatorWaypointAction : int{

    case NONE = 0;
    case ADD = 1;
    case REMOVE = 2;
    case UPDATE = 3;

}