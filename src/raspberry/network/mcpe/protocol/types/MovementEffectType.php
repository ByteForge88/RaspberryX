<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

enum MovementEffectType : int{

    case GLIDE_BOOST = 0;
    case DOLPHIN_BOOST = 1;
    case GEYSER_BOOST = 2;

}