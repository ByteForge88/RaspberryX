<?php

declare(strict_types=1);

namespace raspberry\event\block;

use raspberry\block\Block;

use raspberry\event\Cancellable;
use raspberry\event\CancellableTrait;
use raspberry\event\Event;

use raspberry\item\Item;

use raspberry\math\Facing;
use raspberry\math\Vector3;

use raspberry\player\Player;

use InvalidArgumentException;

/**
 * A placeable item is about to choose a target and orientation.
 */
class BlockPlacementEvent extends Event implements Cancellable{
    use CancellableTrait;

    private Player $player;

    private Block $clickedBlock;

    private int $originalFace;

    private int $face;

    private Vector3 $hitPosition;

    private Item $item;

    public function __construct(Player $player, Block $clickedBlock, int $face, Vector3 $hitPosition, Item $item){
        $this->player = $player;
        $this->clickedBlock = $clickedBlock;
        $this->originalFace = $face;
        $this->setFace($face);
        $this->hitPosition = clone $hitPosition;
        $this->item = clone $item;
    }

    public function getPlayer() : Player{
        return $this->player;
    }

    public function getClickedBlock() : Block{
        return $this->clickedBlock;
    }

    public function getOriginalFace() : int{
        return $this->originalFace;
    }

    public function getFace() : int{
        return $this->face;
    }

    public function setFace(int $face) : void{
        if($face < Facing::DOWN || $face > Facing::EAST){
            throw new InvalidArgumentException("Unknown face {$face}");
        }

        $this->face = $face;
    }

    /**
     * The hit point relative to the clicked block.
     */
    public function getHitPosition() : Vector3{
        return clone $this->hitPosition;
    }

    public function getItem() : Item{
        return clone $this->item;
    }
}