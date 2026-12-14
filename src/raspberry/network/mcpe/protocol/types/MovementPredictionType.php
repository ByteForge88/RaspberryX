<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

enum MovementPredictionType : int{

    case PLAYER = 0;
    case VEHICLE = 1;

}