<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

enum GameTestRotation : int{

    case NONE = 0;
    case ROTATE_90 = 1;
    case ROTATE_180 = 2;
    case ROTATE_270 = 3;

}