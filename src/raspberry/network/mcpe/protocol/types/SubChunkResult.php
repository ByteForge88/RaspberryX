<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

enum SubChunkResult : int{

    case SUCCESS = 1;
    case CHUNK_NOT_FOUND = 2;
    case WRONG_DIMENSION = 3;
    case PLAYER_NOT_FOUND = 4;
    case INDEX_OUT_OF_BOUNDS = 5;
    case SUCCESS_ALL_AIR = 6;

}