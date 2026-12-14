<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

enum StructureRedstoneSaveMode : int{

    case MEMORY = 0;
    case DISK = 1;

}