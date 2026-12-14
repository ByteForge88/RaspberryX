<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

enum StructureBlockMode : int{

    case DATA = 0;
    case SAVE = 1;
    case LOAD = 2;
    case CORNER = 3;
    case INVALID = 4;
    case EXPORT = 5;

}