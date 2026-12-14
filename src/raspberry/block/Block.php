<?php

declare(strict_types=1);

namespace raspberry\block;

use raspberry\block\entity\Banner;
use raspberry\block\entity\Bed;
use raspberry\block\entity\BlockEntity;
use raspberry\block\entity\BlockEntityFactory;
use raspberry\block\entity\DecoratedPot;
use raspberry\block\entity\ShulkerBox;

use raspberry\item\Item;

use raspberry\Server;

use raspberry\world\Position;
use raspberry\world\World;

use InvalidArgumentException;

/**
 * A live coordinate in a world. Read its state again after the world changes.
 */
final class Block{

    private Position $position;

    public function __construct(Position $position){
        $this->position = new Position($position->getFloorX(), $position->getFloorY(), $position->getFloorZ(), $position->getWorld());
    }

    public function getPosition() : Position{
        return clone $this->position;
    }

    public function getWorld() : World{
        return $this->position->getWorld();
    }

    public function getSide(int $face, int $step = 1) : self{
        return new self($this->position->getSide($face, $step));
    }

    public function getState() : BlockState{
        return $this->getWorld()->getBlock($this->position->getFloorX(), $this->position->getFloorY(), $this->position->getFloorZ());
    }

    public function getSecondaryState() : BlockState{
        return $this->getWorld()->getSecondaryBlock($this->position->getFloorX(), $this->position->getFloorY(), $this->position->getFloorZ());
    }

    public function getName() : string{
        return $this->getState()->getName();
    }

    public function getBlockEntity() : ?BlockEntity{
        return $this->getWorld()->getBlockEntity($this->position->getFloorX(), $this->position->getFloorY(), $this->position->getFloorZ());
    }

    public function getBreakInfo() : BlockBreakInfo{
        return BlockBreakInfo::get($this->getName());
    }

    /**
     * Rolls the block's normal loot for the tool, including item data from its block entity.
     *
     * @return list<Item>
     */
    public function getDrops(?Item $tool = null) : array{
        $drops = BlockLoot::getDrops($this->getState(), $tool ?? Item::air());
        return $this->getBlockEntity()?->getDrops($drops) ?? $drops;
    }

    /**
     * The inventory item that pick block selects. Copying extra data includes banner
     * patterns, decorated pot data, and shulker box contents.
     */
    public function getPickItem(bool $withData = false) : ?Item{
        $id = ItemBlocks::getItemIdForBlock($this->getName());

        if($id === null || Server::getInstance()->getItemTypeDictionary()->getRuntimeId($id) === null){
            return null;
        }

        $item = new Item($id);
        $entity = $this->getBlockEntity();

        if($entity instanceof Bed || $entity instanceof Banner || ($withData && ($entity instanceof DecoratedPot || $entity instanceof ShulkerBox))){
            $item = $entity->getDrops([$item])[0] ?? $item;

            if($entity instanceof Banner && !$withData){
                return new Item($item->getId(), 1, $item->getMeta());
            }
        }

        return $item;
    }

    public function setProperty(string $property, string|int|bool $value) : self{
        return $this->setState($this->getState()->withProperty($property, $value));
    }

    public function setType(string $id) : self{
        return $this->setState(Server::getInstance()->getBlockStateRegistry()->getDefaultState($id));
    }

    public function setState(BlockState $state) : self{
        $world = $this->getWorld();
        [$x, $y, $z] = [$this->position->getFloorX(), $this->position->getFloorY(), $this->position->getFloorZ()];

        if($y < $world->getMinY() || $y > $world->getMaxY()){
            throw new InvalidArgumentException("Block position is outside the world's height");
        }

        Server::getInstance()->getBlockStateRegistry()->validate($state);
        $world->setBlock($x, $y, $z, $state);

        if($world->getBlockEntity($x, $y, $z) === null){
            $entity = BlockEntityFactory::create($world->getBlock($x, $y, $z)->getName(), $x, $y, $z);

            if($entity !== null){
                $world->addBlockEntity($entity);
            }
        }

        return $this;
    }
}