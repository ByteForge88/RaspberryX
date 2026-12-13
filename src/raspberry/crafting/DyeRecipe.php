<?php

declare(strict_types=1);

namespace raspberry\crafting;

use raspberry\item\Item;
use raspberry\item\ItemIds;

use Generator;

class DyeRecipe extends ShapelessRecipe{

    // Bedrock's recipe IDs use the legacy dye order, then the four newer dye items.
    public const array DYES = [
        ItemIds::INK_SAC, ItemIds::RED_DYE, ItemIds::GREEN_DYE, ItemIds::COCOA_BEANS,
        ItemIds::LAPIS_LAZULI, ItemIds::PURPLE_DYE, ItemIds::CYAN_DYE, ItemIds::LIGHT_GRAY_DYE,
        ItemIds::GRAY_DYE, ItemIds::PINK_DYE, ItemIds::LIME_DYE, ItemIds::YELLOW_DYE,
        ItemIds::LIGHT_BLUE_DYE, ItemIds::MAGENTA_DYE, ItemIds::ORANGE_DYE, ItemIds::BONE_MEAL,
        ItemIds::BLACK_DYE, ItemIds::BROWN_DYE, ItemIds::BLUE_DYE, ItemIds::WHITE_DYE
    ];

    public const array NEW_DYE_COLORS = [16 => 0, 17 => 3, 18 => 4, 19 => 15];

    private const array WOOL_RECIPES = [
        "wool_dye_wool" => "wool",
        "dye_wool_slab" => "wool_slab",
        "dye_wool_stairs" => "wool_stairs"
    ];

    private RecipeIngredient $colored;

    private function __construct(string $id, RecipeIngredient $colored, RecipeIngredient $dye, Item $result, ?RecipeIngredient $unlock, int $networkId){
        $this->colored = $colored;

        $input = $result->getId() === ItemIds::BED ? [$colored, $dye] : [$dye, $colored];
        parent::__construct($id, self::BLOCK_CRAFTING_TABLE, 50, $input, [$result],
            new RecipeUnlock(RecipeUnlock::CONTEXT_NONE, $unlock === null ? [] : [$unlock]), $networkId);
    }

    /**
     * @return Generator<int, self>
     */
    public static function generate(int $networkId) : Generator{
        foreach(self::DYES as $index => $dyeId){
            $dye = new RecipeIngredient($dyeId, RecipeIngredient::ANY_META, null, [], 1);
            $resultMeta = 15 - (self::NEW_DYE_COLORS[$index] ?? $index);
            $resultColor = BedRecipes::COLORS[$resultMeta];

            foreach(BedRecipes::COLORS as $meta => $color){
                if($meta === $resultMeta){
                    continue;
                }

                $suffix = $index . "_" . (15 - $meta);
                $bed = new RecipeIngredient(ItemIds::BED, $meta, null, [], 1);
                yield new self("bed_dye_" . $suffix, $bed, $dye, new Item(ItemIds::BED, 1, $resultMeta), null, $networkId++);

                foreach(self::WOOL_RECIPES as $prefix => $type){
                    $wool = new RecipeIngredient("minecraft:{$color}_{$type}", 0, null, [], 1);
                    $result = new Item("minecraft:{$resultColor}_{$type}");
                    yield new self($prefix . "_" . $suffix, $wool, $dye, $result, $type === "wool" ? $wool : $dye, $networkId++);
                }
            }
        }
    }

    public function getColoredIngredient() : RecipeIngredient{
        return $this->colored;
    }
}