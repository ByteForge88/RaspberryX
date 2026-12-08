<?php

declare(strict_types=1);

namespace raspberry\crafting;

use raspberry\item\ItemIds;

use raspberry\nbt\tag\ListTag;
use raspberry\nbt\tag\StringTag;
use raspberry\nbt\tag\Tag;

use function array_map;
use function array_unique;
use function count;

class DecoratedPotRecipe extends ShapedRecipe{

    public const string ID = "minecraft:decorated_pot";

    public function getCraftedOutput(array $grid) : array{
        $output = $this->getOutput();
        $sherds = [$grid[1]->getId(), $grid[3]->getId(), $grid[5]->getId(), $grid[7]->getId()];

        if(count(array_unique($sherds)) !== 1 || $sherds[0] !== ItemIds::BRICK){
            $output[0]->getExtraTags()->setTag("sherds", new ListTag(array_map(static fn(string $id) : StringTag => new StringTag($id), $sherds), Tag::TAG_STRING));
        }

        return $output;
    }
}
