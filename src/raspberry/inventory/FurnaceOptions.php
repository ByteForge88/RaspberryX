<?php

declare(strict_types=1);

namespace raspberry\inventory;

use raspberry\nbt\tag\CompoundTag;

use InvalidArgumentException;

final readonly class FurnaceOptions{

    public const int NONE = 0;
    public const int FURNACE = 1;
    public const int BLAST_FURNACE = 2;
    public const int SMOKER = 3;

    public const int LEFT_NONE = 0;
    public const int LEFT_FOOD = 1;
    public const int LEFT_ITEMS = 2;
    public const int LEFT_BLOCKS = 3;
    public const int LEFT_SEARCH = 4;
    public const int LEFT_INVENTORY = 5;

    public const int LAYOUT_NONE = 0;
    public const int LAYOUT_INVENTORY_ONLY = 1;
    public const int LAYOUT_DEFAULT = 2;

    public int $leftTab;

    public bool $filtering;

    public int $layout;

    public function __construct(int $leftTab = self::LEFT_NONE, bool $filtering = false, int $layout = self::LAYOUT_DEFAULT){
        $this->leftTab = $leftTab;
        $this->filtering = $filtering;
        $this->layout = $layout;

        if($leftTab < self::LEFT_NONE || $leftTab > self::LEFT_INVENTORY || $layout < self::LAYOUT_NONE || $layout > self::LAYOUT_DEFAULT){
            throw new InvalidArgumentException("Invalid furnace options");
        }
    }

    public static function fromNbt(CompoundTag $tag) : ?self{
        try{
            return new self($tag->getByte("LeftTab", self::LEFT_NONE), $tag->getByte("Filtering", 0) !== 0,
                $tag->getByte("Layout", self::LAYOUT_DEFAULT));
        }catch(InvalidArgumentException){
            return null;
        }
    }

    public function toNbt() : CompoundTag{
        return new CompoundTag()
            ->setByte("LeftTab", $this->leftTab)
            ->setByte("Filtering", $this->filtering ? 1 : 0)
            ->setByte("Layout", $this->layout);
    }
}