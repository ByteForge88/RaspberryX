<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\player\GraphicsMode;
use raspberry\player\Player;

class PlayerClientOptionsChangeEvent extends PlayerEvent{

    public function __construct(
        Player $player,
        private ?GraphicsMode $oldGraphicsMode,
        private ?bool $oldFilterProfanity,
        private ?GraphicsMode $graphicsMode,
        private ?bool $filterProfanity
    ){
        $this->player = $player;
    }

    public function getOldGraphicsMode() : ?GraphicsMode{
        return $this->oldGraphicsMode;
    }

    public function getOldFilterProfanity() : ?bool{
        return $this->oldFilterProfanity;
    }

    public function getGraphicsMode() : ?GraphicsMode{
        return $this->graphicsMode;
    }

    public function getFilterProfanity() : ?bool{
        return $this->filterProfanity;
    }
}
