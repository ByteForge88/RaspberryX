<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\player\GraphicsMode;
use raspberry\player\Player;

class PlayerClientOptionsChangeEvent extends PlayerEvent{

    private ?GraphicsMode $oldGraphicsMode;

    private ?bool $oldFilterProfanity;

    private ?GraphicsMode $graphicsMode;

    private ?bool $filterProfanity;

    public function __construct(Player $player, ?GraphicsMode $oldGraphicsMode, ?bool $oldFilterProfanity, ?GraphicsMode $graphicsMode, ?bool $filterProfanity){
        $this->oldGraphicsMode = $oldGraphicsMode;
        $this->oldFilterProfanity = $oldFilterProfanity;
        $this->graphicsMode = $graphicsMode;
        $this->filterProfanity = $filterProfanity;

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