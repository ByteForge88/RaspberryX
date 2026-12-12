<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types\inventory;

enum VirtualContainerCloseKind : int{

    case REQUEST = 0;
    case CLOSED = 1;
    case CONFIRMED = 2;

}