<?php

declare(strict_types=1);

namespace raspberry\crafting;

use raspberry\item\Item;
use raspberry\item\ItemIds;

use raspberry\utils\UUID;

class CartographyRecipe extends ShapelessRecipe{

    public const string CLONE = "minecraft:map_clone";
    public const string EXTEND = "minecraft:map_extend";
    public const string LOCK = "minecraft:map_lock";

    private const array RECIPES = [
        self::CLONE => ["442d85ed-8272-4543-a6f1-418f90ded05d", ItemIds::EMPTY_MAP, 2],
        self::EXTEND => ["8b36268c-1829-483c-a0f1-993b7156a8f2", ItemIds::PAPER, 1],
        self::LOCK => ["602234e4-cac1-4353-8bb7-b1ebff70024b", ItemIds::GLASS_PANE, 1]
    ];

    private function __construct(string $id, int $networkId){
        [, $material, $count] = self::RECIPES[$id];
        parent::__construct($id, "cartography_table", 0, [
            new RecipeIngredient(ItemIds::FILLED_MAP, RecipeIngredient::ANY_META, null, [], 1),
            new RecipeIngredient($material, RecipeIngredient::ANY_META, null, [], 1)
        ], [new Item(ItemIds::FILLED_MAP, $count)], null, $networkId);
    }

    /** @return list<self> */
    public static function generate(int $networkId) : array{
        return [
            new self(self::CLONE, $networkId),
            new self(self::EXTEND, $networkId + 1),
            new self(self::LOCK, $networkId + 2)
        ];
    }

    public function getUuid() : UUID{
        return UUID::fromString(self::RECIPES[$this->getId()][0]);
    }
}
