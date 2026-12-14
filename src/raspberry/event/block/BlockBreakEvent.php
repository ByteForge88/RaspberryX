<?php

declare(strict_types=1);

namespace raspberry\event\block;

use raspberry\block\Block;
use raspberry\block\BlockExperience;
use raspberry\block\BlockState;

use raspberry\event\Cancellable;
use raspberry\event\CancellableTrait;
use raspberry\event\Event;

use raspberry\item\Item;

use raspberry\math\Facing;
use raspberry\math\Vector3;

use raspberry\player\Player;

use InvalidArgumentException;

/**
 * A player is about to break a block. Cancelling it puts the block back for the player.
 */
class BlockBreakEvent extends Event implements Cancellable{
    use CancellableTrait;

    private Player $player;

    private BlockState $block;

    private Vector3 $position;

    private Block $targetBlock;

    private Item $tool;

    private int $face;

    private bool $dropsXp;

    private ?int $defaultXp = null;

    private ?int $xp = null;

    /** @var list<Item> */
    private array $drops;

    /**
     * @param list<Item> $drops
     */
    public function __construct(Player $player, BlockState $block, Vector3 $position, array $drops, ?Item $tool = null, int $face = Facing::UP, bool $dropsXp = false){
        $this->player = $player;
        $this->block = $block;
        $this->position = $position;
        $this->drops = $drops;
        $this->targetBlock = $player->getWorld()->getBlockAt($position->getFloorX(), $position->getFloorY(), $position->getFloorZ());
        $this->tool = clone ($tool ?? Item::air());
        $this->face = $face;
        $this->dropsXp = $dropsXp;
    }

    public function getPlayer() : Player{
        return $this->player;
    }

    public function getBlock() : BlockState{
        return $this->block;
    }

    public function getPosition() : Vector3{
        return $this->position;
    }

    public function getTargetBlock() : Block{
        return $this->targetBlock;
    }

    public function getTool() : Item{
        return clone $this->tool;
    }

    public function getFace() : int{
        return $this->face;
    }

    public function getXp() : int{
        if($this->xp !== null){
            return $this->xp;
        }

        return $this->defaultXp ??= $this->dropsXp ? BlockExperience::get($this->block, $this->tool, $this->drops !== []) : 0;
    }

    /**
     * Sets the XP dropped by this break. Pass null to use the vanilla amount.
     */
    public function setXp(?int $xp) : void{
        if($xp !== null && $xp < 0){
            throw new InvalidArgumentException("Block experience cannot be negative");
        }

        $this->xp = $xp;
    }

    /**
     * @return list<Item>
     */
    public function getDrops() : array{
        return $this->drops;
    }

    /**
     * @param list<Item> $drops
     */
    public function setDrops(array $drops) : void{
        if(($this->drops === []) !== ($drops === [])){
            $this->defaultXp = null;
        }

        $this->drops = $drops;
    }
}