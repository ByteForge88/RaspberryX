<?php

declare(strict_types=1);

namespace raspberry\crafting;

use raspberry\item\Item;
use raspberry\item\ItemIds;

use Generator;

class ShulkerBoxDyeRecipe extends ShapelessRecipe{

    public const string UUID = "b3840292-a2a7-4762-a814-32e3e7ee7dc0";

    // Bedrock's recipe IDs use the legacy dye order, then the four newer dye items.
    private const array BOXES = [
        ItemIds::BLACK_SHULKER_BOX, ItemIds::RED_SHULKER_BOX, ItemIds::GREEN_SHULKER_BOX, ItemIds::BROWN_SHULKER_BOX,
        ItemIds::BLUE_SHULKER_BOX, ItemIds::PURPLE_SHULKER_BOX, ItemIds::CYAN_SHULKER_BOX, ItemIds::LIGHT_GRAY_SHULKER_BOX,
        ItemIds::GRAY_SHULKER_BOX, ItemIds::PINK_SHULKER_BOX, ItemIds::LIME_SHULKER_BOX, ItemIds::YELLOW_SHULKER_BOX,
        ItemIds::LIGHT_BLUE_SHULKER_BOX, ItemIds::MAGENTA_SHULKER_BOX, ItemIds::ORANGE_SHULKER_BOX, ItemIds::WHITE_SHULKER_BOX
    ];

    private RecipeIngredient $box;

    private string $result;

    private function __construct(string $id, RecipeIngredient $box, RecipeIngredient $dye, string $result, RecipeUnlock $unlock, int $networkId){
        $this->box = $box;
        $this->result = $result;

        parent::__construct($id, self::BLOCK_CRAFTING_TABLE, 0, [$box, $dye], [new Item($result)], $unlock, $networkId);
    }

    /** @return Generator<int, self> */
    public static function generate(int $networkId) : Generator{
        $plain = new RecipeIngredient(ItemIds::UNDYED_SHULKER_BOX, 0, null, [], 1);
        $shell = new RecipeIngredient(ItemIds::SHULKER_SHELL, RecipeIngredient::ANY_META, null, [], 1);
        $plainUnlock = new RecipeUnlock(RecipeUnlock::CONTEXT_NONE, [$shell]);
        $colorUnlock = new RecipeUnlock(RecipeUnlock::CONTEXT_NONE, [$plain]);

        foreach(DyeRecipe::DYES as $index => $dyeId){
            $dye = new RecipeIngredient($dyeId, RecipeIngredient::ANY_META, null, [], 1);
            $result = self::BOXES[DyeRecipe::NEW_DYE_COLORS[$index] ?? $index];
            yield new self("shulkerBox_shulker_box_color_dye_{$index}_0", $plain, $dye, $result, $plainUnlock, $networkId++);

            foreach(self::BOXES as $color => $boxId){
                if($boxId !== $result){
                    $box = new RecipeIngredient($boxId, 0, null, [], 1);
                    yield new self("shulkerBox_shulker_box_color_block_{$index}_{$color}_0", $box, $dye, $result, $colorUnlock, $networkId++);
                }
            }
        }
    }

    public function getBoxIngredient() : RecipeIngredient{
        return $this->box;
    }

    public function getCraftedOutput(array $grid) : array{
        foreach($grid as $item){
            if($this->box->matches($item)){
                return [$this->dye($item)];
            }
        }

        return [];
    }

    public function dye(Item $box) : Item{
        return $box->withId($this->result)->setCount(1);
    }
}