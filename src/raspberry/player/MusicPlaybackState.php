<?php

declare(strict_types=1);

namespace raspberry\player;

enum MusicPlaybackState : string{

    case LOCAL = "local";
    case ONLINE = "online";
    case NOT_FOUND = "notfound";
    case PENDING = "pending";

}