<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

enum EntityPropertyOverrideAction : int{

    case CLEAR_ALL = 0;
    case REMOVE = 1;
    case SET_INT = 2;
    case SET_FLOAT = 3;

}