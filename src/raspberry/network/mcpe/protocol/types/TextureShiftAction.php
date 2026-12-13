<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

enum TextureShiftAction : int{

    case INVALID = 0;
    case INITIALIZE = 1;
    case START = 2;
    case SET_ENABLED = 3;
    case SYNC = 4;

}