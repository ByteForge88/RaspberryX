<?php

declare(strict_types=1);

namespace raspberry\inventory;

use raspberry\nbt\tag\CompoundTag;

use InvalidArgumentException;

final readonly class InventoryOptions{

    public const int LEFT_NONE = 0;
    public const int LEFT_CONSTRUCTION = 1;
    public const int LEFT_EQUIPMENT = 2;
    public const int LEFT_ITEMS = 3;
    public const int LEFT_NATURE = 4;
    public const int LEFT_SEARCH = 5;
    public const int LEFT_SURVIVAL = 6;

    public const int RIGHT_NONE = 0;
    public const int RIGHT_FULL_SCREEN = 1;
    public const int RIGHT_CRAFTING = 2;
    public const int RIGHT_ARMOR = 3;

    public const int LAYOUT_NONE = 0;
    public const int LAYOUT_INVENTORY_ONLY = 1;
    public const int LAYOUT_DEFAULT = 2;
    public const int LAYOUT_RECIPE_BOOK_ONLY = 3;

    public int $leftTab;

    public int $rightTab;

    public bool $filtering;

    public int $inventoryLayout;

    public int $craftingLayout;

    public function __construct(
        int $leftTab = self::LEFT_NONE,
        int $rightTab = self::RIGHT_NONE,
        bool $filtering = false,
        int $inventoryLayout = self::LAYOUT_DEFAULT,
        int $craftingLayout = self::LAYOUT_DEFAULT
    ){
        $this->leftTab = $leftTab;
        $this->rightTab = $rightTab;
        $this->filtering = $filtering;
        $this->inventoryLayout = $inventoryLayout;
        $this->craftingLayout = $craftingLayout;

        if($leftTab < self::LEFT_NONE || $leftTab > self::LEFT_SURVIVAL || $rightTab < self::RIGHT_NONE || $rightTab > self::RIGHT_ARMOR ||
            $inventoryLayout < self::LAYOUT_NONE || $inventoryLayout > self::LAYOUT_RECIPE_BOOK_ONLY ||
            $craftingLayout < self::LAYOUT_NONE || $craftingLayout > self::LAYOUT_RECIPE_BOOK_ONLY){
            throw new InvalidArgumentException("Invalid inventory options");
        }
    }

    public static function fromNbt(CompoundTag $tag) : ?self{
        try{
            return new self($tag->getByte("LeftTab", self::LEFT_NONE), $tag->getByte("RightTab", self::RIGHT_NONE),
                $tag->getByte("Filtering", 0) !== 0, $tag->getByte("InventoryLayout", self::LAYOUT_DEFAULT),
                $tag->getByte("CraftingLayout", self::LAYOUT_DEFAULT));
        }catch(InvalidArgumentException){
            return null;
        }
    }

    public function toNbt() : CompoundTag{
        return new CompoundTag()
            ->setByte("LeftTab", $this->leftTab)
            ->setByte("RightTab", $this->rightTab)
            ->setByte("Filtering", $this->filtering ? 1 : 0)
            ->setByte("InventoryLayout", $this->inventoryLayout)
            ->setByte("CraftingLayout", $this->craftingLayout);
    }
}