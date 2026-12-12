<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types\inventory;

enum CursorItemDragState : int{

    case START = 0;
    case STOP = 1;

}