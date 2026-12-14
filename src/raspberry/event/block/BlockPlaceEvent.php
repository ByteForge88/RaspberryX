<?php

declare(strict_types=1);

namespace raspberry\event\block;

use raspberry\block\Block;
use raspberry\block\BlockState;

use raspberry\event\Cancellable;
use raspberry\event\CancellableTrait;
use raspberry\event\Event;

use raspberry\item\Item;

use raspberry\math\Vector3;

use raspberry\player\Player;

/**
 * A player is about to place a block. Cancelling it keeps the item and takes the block back
 * for the player.
 */
class BlockPlaceEvent extends Event implements Cancellable{
    use CancellableTrait;

    private Player $player;

    private BlockState $block;

    private Vector3 $position;

    private Item $item;

    private ?Block $clickedBlock;

    private ?int $face;

    public function __construct(Player $player, BlockState $block, Vector3 $position, Item $item, ?Block $clickedBlock = null, ?int $face = null){
        $this->player = $player;
        $this->block = $block;
        $this->position = clone $position;
        $this->item = clone $item;
        $this->clickedBlock = $clickedBlock;
        $this->face = $face;
    }

    public function getPlayer() : Player{
        return $this->player;
    }

    /**
     * The block as it will be placed, turned to face the right way.
     */
    public function getBlock() : BlockState{
        return $this->block;
    }

    public function setBlock(BlockState $block) : void{
        $this->block = $block;
    }

    public function setBlockProperty(string $property, string|int|bool $value) : void{
        $this->block = $this->block->withProperty($property, $value);
    }

    public function getClickedBlock() : ?Block{
        return $this->clickedBlock;
    }

    public function getFace() : ?int{
        return $this->face;
    }

    public function getTargetBlock() : Block{
        $world = $this->clickedBlock?->getWorld() ?? $this->player->getWorld();
        return $world->getBlockAt($this->position->getFloorX(), $this->position->getFloorY(), $this->position->getFloorZ());
    }

    public function getPosition() : Vector3{
        return clone $this->position;
    }

    public function getItem() : Item{
        return clone $this->item;
    }
}