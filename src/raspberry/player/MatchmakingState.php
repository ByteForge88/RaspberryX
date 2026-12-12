<?php

declare(strict_types=1);

namespace raspberry\player;

enum MatchmakingState : int{

    case IDLE = 0;
    case MATCHMAKING = 1;
    case MATCH_FOUND = 2;
    case CANCELED = 3;
    case PLAYER_LEFT_PARTY = 4;
    case PLAYER_LEFT_SERVER = 5;
    case SERVER_SHUTDOWN = 6;
    case TIMED_OUT = 7;
    case REQUEUE_AS_PARTY = 8;

}