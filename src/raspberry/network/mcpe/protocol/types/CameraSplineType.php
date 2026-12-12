<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

enum CameraSplineType : string{

    case CATMULL_ROM = "catmullrom";
    case LINEAR = "linear";

}