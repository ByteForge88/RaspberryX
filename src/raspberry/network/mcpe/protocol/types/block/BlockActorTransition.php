<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types\block;

enum BlockActorTransition : int{

    case BLOCK_TO_ACTOR = 1;
    case ACTOR_TO_BLOCK = 2;

}