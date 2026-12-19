<?php

declare(strict_types=1);

namespace raspberry\crafting;

use raspberry\item\Item;
use raspberry\item\ItemIds;

use raspberry\nbt\tag\CompoundTag;
use raspberry\nbt\tag\ListTag;
use raspberry\nbt\tag\Tag;

use raspberry\utils\UUID;

use function count;

final class ShieldDecorationRecipe extends CraftingRecipe{

    public const string ID = "minecraft:shield_decoration";

    private const string UUID = "00000000-0000-0000-0000-0000000000c8";

    private RecipeIngredient $shield;
    private RecipeIngredient $banner;

    public function __construct(int $networkId){
        parent::__construct(self::ID, self::BLOCK_CRAFTING_TABLE, 0, [], null, $networkId);
        $this->shield = new RecipeIngredient(ItemIds::SHIELD, RecipeIngredient::ANY_META, null, [], 1);
        $this->banner = new RecipeIngredient(ItemIds::BANNER, RecipeIngredient::ANY_META, null, [], 1);
    }

    public function getUuid() : UUID{
        return UUID::fromString(self::UUID);
    }

    public function getIngredients() : array{
        return [$this->shield, $this->banner];
    }

    public function match(array $grid, int $size, int $times) : ?array{
        if($times !== 1 || ($size !== 2 && $size !== 3) || count($grid) !== $size * $size){
            return null;
        }

        $slots = $this->findInputs($grid);
        return $slots === null ? null : [$slots[0] => $this->shield, $slots[1] => $this->banner];
    }

    public function getCraftedOutput(array $grid) : array{
        $slots = $this->findInputs($grid);
        if($slots === null){
            return [];
        }

        $shield = $grid[$slots[0]]->withCount(1);
        $banner = clone $grid[$slots[1]];
        $data = $shield->getExtraTags();
        $design = $banner->getExtraTags();

        if($design->getInt("Type") === 1){
            $data->setInt("Base", 15);
            $data->setTag("Patterns", new ListTag([(new CompoundTag())->setInt("Color", 15)->setString("Pattern", "ill")], Tag::TAG_COMPOUND));
            return [$shield];
        }

        $data->setInt("Base", $banner->getMeta());
        $data->setInt("Type", 0);
        $patterns = $design->getListTag("Patterns");
        if($patterns !== null && $patterns->getTagType() === Tag::TAG_COMPOUND){
            $data->setTag("Patterns", $patterns);
        }

        $version = $design->getInt("BlockEntityVersion");
        if($version !== null){
            $data->setInt("BlockEntityVersion", $version);
        }

        return [$shield];
    }

    /** @return array{int, int}|null */
    private function findInputs(array $grid) : ?array{
        $shield = null;
        $banner = null;
        foreach($grid as $slot => $item){
            if($item->isNull()){
                continue;
            }

            if($shield === null && $this->shield->matches($item) && $item->getExtraTags()->getTag("Base") === null){
                $shield = $slot;
            }elseif($banner === null && $this->banner->matches($item) && $item->getMeta() >= 0 && $item->getMeta() <= 15){
                $banner = $slot;
            }else{
                return null;
            }
        }

        return $shield !== null && $banner !== null ? [$shield, $banner] : null;
    }
}