<?php

declare(strict_types=1);

namespace raspberry\player;

enum AudioContentPlaybackType : string{

    case MUSIC = "music";
    case SOUND = "sound";
    case CONCURRENT_MUSIC = "concurrentmusic";

}