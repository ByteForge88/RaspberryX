<?php

declare(strict_types=1);

namespace raspberry\crafting;

use raspberry\item\Item;
use raspberry\item\ItemIds;

use Generator;

class BedRecipes{

    /** wool colors in bed data value order */
    private const array COLORS = [
        "white", "orange", "magenta", "light_blue", "yellow", "lime", "pink", "gray",
        "light_gray", "cyan", "purple", "blue", "brown", "green", "red", "black"
    ];

    /**
     * @param list<string> $plankIds
     * @return Generator<int, ShapedRecipe>
     */
    public static function generate(array $plankIds, int $networkId) : Generator{
        $planks = new RecipeIngredient(null, RecipeIngredient::ANY_META, "minecraft:planks", $plankIds, 1);
        $bamboo = new RecipeIngredient(ItemIds::BAMBOO_PLANKS, RecipeIngredient::ANY_META, null, [], 1);

        foreach(self::COLORS as $meta => $color){
            $wool = new RecipeIngredient("minecraft:{$color}_wool", 0, null, [], 1);
            $dye = new RecipeIngredient("minecraft:{$color}_dye", RecipeIngredient::ANY_META, null, [], 1);
            $bed = new Item(ItemIds::BED, 1, $meta);
            $legacyUnlock = match($meta){
                0 => [15, 19, ItemIds::BONE_MEAL],
                11 => [4, 18, ItemIds::LAPIS_LAZULI],
                12 => [3, 17, ItemIds::COCOA_BEANS],
                15 => [0, 16, ItemIds::INK_SAC],
                default => null
            };

            if($legacyUnlock !== null){
                [$legacyId, $id, $legacyDye] = $legacyUnlock;
                $legacyIngredient = new RecipeIngredient($legacyDye, RecipeIngredient::ANY_META, null, [], 1);
                yield new ShapedRecipe("bed_color_{$legacyId}", "crafting_table", 1, 3, 2, [
                    $wool, $wool, $wool, $planks, $planks, $planks
                ], [$bed], new RecipeUnlock(RecipeUnlock::CONTEXT_NONE, [$wool, $legacyIngredient]), $networkId++);
            }else{
                $id = 15 - $meta;
            }

            yield new ShapedRecipe("bed_color_{$id}", "crafting_table", 1, 3, 2, [
                $wool, $wool, $wool, $planks, $planks, $planks
            ], [$bed], new RecipeUnlock(RecipeUnlock::CONTEXT_NONE, [$wool, $dye]), $networkId++);
            yield new ShapedRecipe("bed_color_bamboo_{$meta}", "crafting_table", 2, 3, 2, [
                $wool, $wool, $wool, $bamboo, $bamboo, $bamboo
            ], [$bed], new RecipeUnlock(RecipeUnlock::CONTEXT_NONE, [$wool]), $networkId++);
        }
    }
}
