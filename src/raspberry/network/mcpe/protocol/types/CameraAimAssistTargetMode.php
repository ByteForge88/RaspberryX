<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

enum CameraAimAssistTargetMode : int{

    case ANGLE = 0;
    case DISTANCE = 1;

}