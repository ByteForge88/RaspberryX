<?php

declare(strict_types=1);

namespace raspberry\world\map;

use raspberry\block\BlockCollision;
use raspberry\block\BlockState;
use raspberry\block\BlockStateIds;
use raspberry\block\BlockStateRegistry;

use raspberry\native\Native;

use function count;
use function preg_match;
use function str_contains;

class MapColors{

    private const array DYES = [
        "white" => 0xffffff, "orange" => 0xd87f33, "magenta" => 0xb24cd8, "light_blue" => 0x6699d8,
        "yellow" => 0xe5e533, "lime" => 0x7fcc19, "pink" => 0xf27fa5, "gray" => 0x4c4c4c,
        "light_gray" => 0x999999, "cyan" => 0x4c7f99, "purple" => 0x7f3fb2, "blue" => 0x334cb2,
        "brown" => 0x664c33, "green" => 0x667f33, "red" => 0x993333, "black" => 0x191919
    ];

    private static bool $taught = false;

    /**
     * @internal
     */
    public static function teach(BlockStateRegistry $registry) : void{
        if(self::$taught){
            return;
        }

        $colors = [];

        foreach($registry->getBlockNames() as $name){
            $color = self::colorOf($registry->getDefaultState($name));

            foreach($registry->getAllStates($name) as $state){
                $colors[BlockStateIds::get($state)] = $color;
            }
        }

        $ffi = Native::get();
        $count = count($colors);
        $ids = $ffi->new("uint32_t[{$count}]");
        $rgb = $ffi->new("uint32_t[{$count}]");
        $index = 0;

        foreach($colors as $id => $color){
            $ids[$index] = $id;
            $rgb[$index++] = $color;
        }

        $ffi->rx_map_colors($ids, $rgb, $count);
        self::$taught = true;
    }

    private static function colorOf(BlockState $state) : int{
        $name = $state->getName();

        if(preg_match('/^minecraft:(light_gray|light_blue|[a-z]+)_(wool|carpet|concrete|concrete_powder|terracotta|glazed_terracotta)$/D', $name, $match) === 1){
            return self::DYES[$match[1]] ?? 0x707070;
        }

        return match(true){
            $name === "minecraft:grass_block", $name === "minecraft:slime" => 0x7fb238,
            $name === "minecraft:moss_block", str_contains($name, "_leaves"), str_contains($name, "azalea") => 0x407020,
            $name === "minecraft:grass_path", $name === "minecraft:dirt", $name === "minecraft:farmland",
                $name === "minecraft:coarse_dirt", $name === "minecraft:rooted_dirt" => 0x976d4d,
            $name === "minecraft:water", $name === "minecraft:flowing_water", $name === "minecraft:bubble_column" => 0x4040ff,
            $name === "minecraft:lava", $name === "minecraft:flowing_lava" => 0xff0000,
            str_contains($name, "snow"), $name === "minecraft:powder_snow" => 0xffffff,
            str_contains($name, "ice") => 0xa0a0ff,
            $name === "minecraft:gravel" => 0x707070,
            str_contains($name, "red_sand"), str_contains($name, "terracotta") => 0xd87f33,
            str_contains($name, "sand"), str_contains($name, "end_stone") => 0xf7e9a3,
            str_contains($name, "glass") => 0,
            str_contains($name, "obsidian"), str_contains($name, "deepslate"), str_contains($name, "blackstone") => 0x303030,
            str_contains($name, "planks"), str_contains($name, "_log"), str_contains($name, "_wood") => 0x8f7748,
            str_contains($name, "netherrack"), str_contains($name, "nether_brick") => 0x700202,
            BlockCollision::isSolid($state) => 0x707070,
            default => 0
        };
    }
}
