<?php

declare(strict_types=1);

namespace raspberry\crafting;

use raspberry\item\Item;
use raspberry\item\ItemIds;

use raspberry\nbt\tag\ByteArrayTag;
use raspberry\nbt\tag\CompoundTag;
use raspberry\nbt\tag\IntTag;
use raspberry\nbt\tag\ListTag;
use raspberry\nbt\tag\Tag;

use raspberry\utils\UUID;

use function array_search;
use function chr;
use function count;
use function intdiv;
use function ord;
use function strlen;

final class FireworkRecipe extends CraftingRecipe{

    public const string ID = "minecraft:fireworks";

    private const string UUID = "00000000-0000-0000-0000-000000000002";

    private const array DYE_COLORS = [
        0x1d1d21, 0xb02e26, 0x5e7c16, 0x835432,
        0x3c44aa, 0x8932b8, 0x169c9c, 0x9d9d97,
        0x474f52, 0xf38baa, 0x80c71f, 0xfed83d,
        0x3ab3da, 0xc74ebd, 0xf9801d, 0xf0f0f0
    ];

    private const array SHAPES = [
        ItemIds::FIRE_CHARGE => 1,
        ItemIds::GOLD_NUGGET => 2,
        ItemIds::CREEPER_HEAD => 3,
        ItemIds::DRAGON_HEAD => 3,
        ItemIds::PIGLIN_HEAD => 3,
        ItemIds::PLAYER_HEAD => 3,
        ItemIds::SKELETON_SKULL => 3,
        ItemIds::WITHER_SKELETON_SKULL => 3,
        ItemIds::ZOMBIE_HEAD => 3,
        ItemIds::FEATHER => 4
    ];

    public function __construct(int $networkId){
        parent::__construct(self::ID, self::BLOCK_CRAFTING_TABLE, 0, [], null, $networkId);
    }

    public function getUuid() : UUID{
        return UUID::fromString(self::UUID);
    }

    public function getIngredients() : array{
        return [];
    }

    public function match(array $grid, int $size, int $times) : ?array{
        if(($size !== 2 && $size !== 3) || count($grid) !== $size * $size || $times < 1){
            return null;
        }

        $matched = [];

        foreach($grid as $slot => $item){
            if($item->isNull()){
                continue;
            }

            if($item->getCount() < $times){
                return null;
            }

            $matched[$slot] = new RecipeIngredient($item->getId(), $item->getMeta(), null, [], 1);
        }

        return self::craft($grid) !== null ? $matched : null;
    }

    public function getCraftedOutput(array $grid) : array{
        $result = self::craft($grid);
        return $result === null ? [] : [$result];
    }

    /**
     * @param list<Item> $grid
     */
    private static function craft(array $grid) : ?Item{
        $paper = 0;
        $powder = 0;
        $shape = 0;
        $trail = false;
        $flicker = false;
        $colors = "";
        $stars = [];

        foreach($grid as $item){
            if($item->isNull()){
                continue;
            }

            $id = $item->getId();

            if(isset(self::SHAPES[$id])){
                if($shape !== 0){
                    return null;
                }

                $shape = self::SHAPES[$id];
                continue;
            }

            switch($id){
                case ItemIds::PAPER:
                    ++$paper;
                    break;
                case ItemIds::GUNPOWDER:
                    ++$powder;
                    break;
                case ItemIds::FIREWORK_STAR:
                    $stars[] = $item;
                    break;
                case ItemIds::DIAMOND:
                    $trail = true;
                    break;
                case ItemIds::GLOWSTONE_DUST:
                    $flicker = true;
                    break;
                default:
                    $dye = array_search($id, DyeRecipe::DYES, true);

                    if($dye === false){
                        return null;
                    }

                    $colors .= chr(DyeRecipe::NEW_DYE_COLORS[$dye] ?? $dye);
            }
        }

        if($paper === 1 && $powder >= 1 && $powder <= 3 && $colors === "" && $shape === 0 && !$trail && !$flicker && count($stars) <= 8 - $powder){
            $rocket = new Item(ItemIds::FIREWORK_ROCKET, 3);
            $explosions = new ListTag([], Tag::TAG_COMPOUND);

            foreach($stars as $star){
                $explosions->push(self::getExplosion($star));
            }

            $rocket->getExtraTags()->setTag("Fireworks", (new CompoundTag())->setByte("Flight", $powder)->setTag("Explosions", $explosions));
            return $rocket;
        }

        if($paper !== 0 || $colors === ""){
            return null;
        }

        if($powder === 1 && $stars === []){
            $star = new Item(ItemIds::FIREWORK_STAR, 1, ord($colors[0]));
            $star->getExtraTags()->setTag("FireworksItem", self::explosion($colors, $shape, $trail, $flicker));
            $star->getExtraTags()->setInt("customColor", self::mixColors($colors));
            return $star;
        }

        if($powder !== 0 || count($stars) !== 1 || $shape !== 0 || $trail || $flicker){
            return null;
        }

        $star = (clone $stars[0])->setCount(1);
        $explosion = self::getExplosion($star)->setTag("FireworkFade", new ByteArrayTag($colors));
        $tags = $star->getExtraTags();
        $tags->setTag("FireworksItem", $explosion);

        if(!($tags->getTag("customColor") instanceof IntTag)){
            $tags->setInt("customColor", self::mixColors($explosion->getTag("FireworkColor")->getValue()));
        }

        return $star;
    }

    private static function getExplosion(Item $star) : CompoundTag{
        $explosion = $star->getExtraTags()->getTag("FireworksItem");
        $colors = $explosion instanceof CompoundTag ? $explosion->getTag("FireworkColor") : null;

        if($colors instanceof ByteArrayTag && $colors->getValue() !== ""){
            return clone $explosion;
        }

        $color = $star->getMeta();
        return self::explosion(chr(isset(self::DYE_COLORS[$color]) ? $color : 0), 0, false, false);
    }

    private static function explosion(string $colors, int $shape, bool $trail, bool $flicker) : CompoundTag{
        return (new CompoundTag())
            ->setTag("FireworkColor", new ByteArrayTag($colors))
            ->setTag("FireworkFade", new ByteArrayTag(""))
            ->setByte("FireworkFlicker", (int) $flicker)
            ->setByte("FireworkTrail", (int) $trail)
            ->setByte("FireworkType", $shape);
    }

    private static function mixColors(string $colors) : int{
        $red = $green = $blue = 0;
        $count = strlen($colors);

        for($i = 0; $i < $count; ++$i){
            $rgb = self::DYE_COLORS[ord($colors[$i])] ?? self::DYE_COLORS[0];
            $red += $rgb >> 16;
            $green += ($rgb >> 8) & 0xff;
            $blue += $rgb & 0xff;
        }

        return -0x1000000 | (intdiv($red, $count) << 16) | (intdiv($green, $count) << 8) | intdiv($blue, $count);
    }
}