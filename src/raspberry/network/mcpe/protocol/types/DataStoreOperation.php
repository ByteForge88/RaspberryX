<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

enum DataStoreOperation : int{

    case UPDATE = 0;
    case CHANGE = 1;
    case REMOVE = 2;

}