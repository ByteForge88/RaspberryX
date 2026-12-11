<?php

declare(strict_types=1);

namespace raspberry\player;

enum GraphicsMode : int{

    case SIMPLE = 0;
    case FANCY = 1;
    case ADVANCED = 2;
    case RAY_TRACED = 3;
}
