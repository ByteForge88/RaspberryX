<?php

declare(strict_types=1);

namespace raspberry\block\entity;

use raspberry\block\BlockProperties;
use raspberry\block\BlockState;

use raspberry\item\Item;
use raspberry\item\ItemIds;

use raspberry\math\Facing;

use raspberry\nbt\tag\CompoundTag;

use raspberry\world\World;

use function array_filter;
use function array_values;

class ChiseledBookshelf extends BlockEntity{

    private const int SIZE = 6;

    /** @var array<int, Item> */
    private array $books = [];

    private int $lastSlot = -1;

    public function getSaveId() : string{
        return "ChiseledBookshelf";
    }

    public function getSignal() : int{
        return $this->lastSlot + 1;
    }

    public static function isBook(Item $item) : bool{
        return !$item->isNull() && ($item->getId() === ItemIds::BOOK || $item->getId() === ItemIds::ENCHANTED_BOOK || Lectern::isBook($item));
    }

    public static function getClickedSlot(BlockState $block, int $face, float $x, float $y, float $z) : ?int{
        if(Facing::fromLegacyDirection($block->getProperty(BlockProperties::DIRECTION)) !== $face){
            return null;
        }

        $horizontal = match($face){
            Facing::NORTH => 1 - $x,
            Facing::SOUTH => $x,
            Facing::WEST => $z,
            Facing::EAST => 1 - $z,
            default => 0.0
        };

        $column = $horizontal < 0.375 ? 0 : ($horizontal < 0.6875 ? 1 : 2);
        return ($y >= 0.5 ? 0 : 3) + $column;
    }

    public function takeBook(World $world, int $slot) : ?Item{
        $book = $this->books[$slot] ?? null;

        if($book !== null){
            unset($this->books[$slot]);
            $this->update($world, $slot);
        }

        return $book;
    }

    public function putBook(World $world, int $slot, Item $item) : bool{
        if($slot < 0 || $slot >= self::SIZE || isset($this->books[$slot]) || !self::isBook($item)){
            return false;
        }

        $this->books[$slot] = (clone $item)->setCount(1);
        $this->update($world, $slot);
        return true;
    }

    public function readData(CompoundTag $nbt) : void{
        $this->books = array_filter(ContainerBlockEntity::readItems($nbt, self::SIZE), self::isBook(...));

        foreach($this->books as $book){
            $book->setCount(1);
        }

        $slot = $nbt->getInt("LastInteractedSlot", -1) ?? -1;
        $this->lastSlot = $slot >= 0 && $slot < self::SIZE ? $slot : -1;
    }

    public function writeData(CompoundTag $nbt) : void{
        $nbt->setTag("Items", ContainerBlockEntity::writeItems($this->books));
        $nbt->setInt("LastInteractedSlot", $this->lastSlot);
    }

    public function onBreak(World $world) : array{
        $books = array_values($this->books);
        $this->books = [];
        return $books;
    }

    private function update(World $world, int $slot) : void{
        $this->lastSlot = $slot;
        $this->setChanged();
        $bits = 0;

        foreach($this->books as $filled => $_){
            $bits |= 1 << $filled;
        }

        [$x, $y, $z] = [$this->getX(), $this->getY(), $this->getZ()];
        $block = $world->getBlock($x, $y, $z);
        $world->setBlock($x, $y, $z, $block->withProperty(BlockProperties::BOOKS_STORED, $bits));
        $world->sendBlockEntity($this);
    }
}
