<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

enum WorldClockOperation : int{

    case SYNC_STATE = 0;
    case INITIALIZE_REGISTRY = 1;
    case ADD_MARKERS = 2;
    case REMOVE_MARKERS = 3;

}