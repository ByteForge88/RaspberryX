<?php

declare(strict_types=1);

namespace raspberry\world\map;

use raspberry\block\BlockCollision;
use raspberry\block\BlockProperties;
use raspberry\block\BlockState;
use raspberry\block\BlockStateIds;
use raspberry\block\BlockStateRegistry;

use raspberry\native\Native;

use raspberry\world\biome\BiomeRegistry;

use function count;
use function preg_match;
use function str_contains;

class MapColors{

    private const int BIOME_WATER = 0x1000000;

    //Base colors from the map color table, before terrain shading.
    private const array DYES = [
        "white" => 0xffffff, "orange" => 0xd87f33, "magenta" => 0xb24cd8, "light_blue" => 0x6699d8,
        "yellow" => 0xe5e533, "lime" => 0x7fcc19, "pink" => 0xf27fa5, "gray" => 0x4c4c4c,
        "light_gray" => 0x999999, "cyan" => 0x4c7f99, "purple" => 0x7f3fb2, "blue" => 0x334cb2,
        "brown" => 0x664c33, "green" => 0x667f33, "red" => 0x993333, "black" => 0x191919
    ];

    private const array TERRACOTTA = [
        "white" => 0xd1b1a1, "orange" => 0x9f5224, "magenta" => 0x95576c, "light_blue" => 0x706c8a,
        "yellow" => 0xba8524, "lime" => 0x677535, "pink" => 0xa04d4e, "gray" => 0x392923,
        "light_gray" => 0x876b62, "cyan" => 0x575c5c, "purple" => 0x7a4958, "blue" => 0x4c3e5c,
        "brown" => 0x4c3223, "green" => 0x4c522a, "red" => 0x8e3c2e, "black" => 0x251610
    ];

    private const array WOOD = [
        "oak" => 0x8f7748, "spruce" => 0x815631, "birch" => 0xf7e9a3, "jungle" => 0x976d4d,
        "acacia" => 0xd87f33, "dark_oak" => 0x664c33, "mangrove" => 0x993333, "cherry" => 0xd1b1a1,
        "pale_oak" => 0xfffcf5, "bamboo" => 0xe5e533, "crimson" => 0x943f61, "warped" => 0x3a8e8c
    ];

    private const array LOG_SIDES = [
        "oak" => 0x815631, "birch" => 0xfffcf5, "jungle" => 0x815631, "acacia" => 0x707070,
        "mangrove" => 0x815631, "cherry" => 0x392923, "pale_oak" => 0x707070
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
            foreach($registry->getAllStates($name) as $state){
                $colors[BlockStateIds::get($state)] = self::colorOf($state);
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

        $biomes = BiomeRegistry::getAll();
        $biomeCount = count($biomes);
        $biomeIds = $ffi->new("uint32_t[{$biomeCount}]");
        $water = $ffi->new("uint32_t[{$biomeCount}]");
        $index = 0;

        foreach($biomes as $id => $biome){
            $biomeIds[$index] = $id;
            $water[$index++] = $biome->getMapWaterColor() & 0xffffff;
        }

        $ffi->rx_map_colors_with_biomes($ids, $rgb, $count, $biomeIds, $water, $biomeCount);
        self::$taught = true;
    }

    private static function colorOf(BlockState $state) : int{
        $name = $state->getName();

        if(preg_match('/^minecraft:(light_gray|light_blue|[a-z]+)_(wool|carpet|concrete|concrete_powder|terracotta|glazed_terracotta|stained_glass|candle|shulker_box)$/D', $name, $match) === 1){
            $palette = $match[2] === "terracotta" ? self::TERRACOTTA : self::DYES;
            if(isset($palette[$match[1]])){
                return $palette[$match[1]];
            }
        }

        if(preg_match('/^minecraft:(stripped_)?(dark_oak|pale_oak|[a-z]+)_(planks|log|wood|stem|sign|wall_sign|hanging_sign|pressure_plate|trapdoor|stairs|slab|fence_gate|fence|door)$/D', $name, $match) === 1 &&
            isset(self::WOOD[$match[2]])){
            [, $stripped, $wood, $part] = $match;

            if($part === "log" && $state->hasProperty(BlockProperties::PILLAR_AXIS) && $state->getProperty(BlockProperties::PILLAR_AXIS) !== "y"){
                if($stripped !== ""){
                    return $wood === "cherry" ? 0xa04d4e : self::WOOD[$wood];
                }

                return self::LOG_SIDES[$wood] ?? self::WOOD[$wood];
            }

            if($part === "wood"){
                return match($wood){
                    "acacia" => 0x4c4c4c,
                    "cherry" => $stripped === "" ? 0x392923 : 0xa04d4e,
                    "pale_oak" => $stripped === "" ? 0x707070 : self::WOOD[$wood],
                    default => self::WOOD[$wood]
                };
            }

            return self::WOOD[$wood];
        }

        return match(true){
            $name === "minecraft:grass_block", $name === "minecraft:slime" => 0x7fb238,
            $name === "minecraft:pale_oak_leaves" => 0xa7a7a7,
            $name === "minecraft:cherry_leaves" => 0xf27fa5,
            $name === "minecraft:moss_block", $name === "minecraft:moss_carpet" => 0x667f33,
            $name === "minecraft:pale_moss_block", $name === "minecraft:pale_moss_carpet" => 0x999999,
            str_contains($name, "_leaves"), str_contains($name, "azalea") => 0x007c00,
            $name === "minecraft:grass_path", $name === "minecraft:dirt", $name === "minecraft:farmland",
                $name === "minecraft:coarse_dirt", $name === "minecraft:rooted_dirt", $name === "minecraft:packed_mud",
                str_contains($name, "granite") => 0x976d4d,
            $name === "minecraft:water", $name === "minecraft:flowing_water", $name === "minecraft:bubble_column",
                $name === "minecraft:kelp", $name === "minecraft:seagrass" => self::BIOME_WATER,
            $name === "minecraft:lava", $name === "minecraft:flowing_lava", $name === "minecraft:tnt",
                $name === "minecraft:fire", $name === "minecraft:redstone_block" => 0xff0000,
            str_contains($name, "snow"), $name === "minecraft:powder_snow" => 0xffffff,
            $name === "minecraft:ice", $name === "minecraft:blue_ice", $name === "minecraft:frosted_ice",
                str_contains($name, "packed_ice") => 0xa0a0ff,
            $name === "minecraft:clay", $name === "minecraft:heavy_core" => 0xa4a8b8,
            $name === "minecraft:gold_block" => 0xfaee4d,
            $name === "minecraft:iron_block" => 0xa7a7a7,
            $name === "minecraft:diamond_block", $name === "minecraft:beacon", $name === "minecraft:conduit",
                str_contains($name, "prismarine_brick"), str_contains($name, "dark_prismarine") => 0x5cdbd5,
            str_contains($name, "prismarine") => 0x4c7f99,
            $name === "minecraft:lapis_block" => 0x4a80ff,
            $name === "minecraft:emerald_block" => 0x00d93a,
            $name === "minecraft:raw_iron_block" => 0xd8af93,
            $name === "minecraft:podzol" => 0x815631,
            $name === "minecraft:glow_lichen", $name === "minecraft:verdant_froglight" => 0x7fa796,
            str_contains($name, "red_sand"), str_contains($name, "terracotta") => 0xd87f33,
            $name === "minecraft:sand", $name === "minecraft:suspicious_sand", $name === "minecraft:glowstone",
                str_contains($name, "sandstone"), str_contains($name, "end_stone"), str_contains($name, "end_brick") => 0xf7e9a3,
            str_contains($name, "glass") => 0,
            str_contains($name, "deepslate") => 0x646464,
            str_contains($name, "obsidian"), str_contains($name, "blackstone") => 0x191919,
            $name === "minecraft:netherrack", $name === "minecraft:nether_gold_ore", $name === "minecraft:quartz_ore",
                str_contains($name, "nether_brick") => 0x700200,
            str_contains($name, "quartz"), str_contains($name, "diorite") => 0xfffcf5,
            $name === "minecraft:crafting_table", $name === "minecraft:cartography_table",
                $name === "minecraft:barrel", $name === "minecraft:chest", $name === "minecraft:trapped_chest",
                $name === "minecraft:bookshelf", $name === "minecraft:chiseled_bookshelf" => 0x8f7748,
            $name === "minecraft:crimson_nylium" => 0xbd3031,
            $name === "minecraft:warped_nylium" => 0x167e86,
            $name === "minecraft:warped_wart_block" => 0x14b485,
            BlockCollision::isSolid($state) => 0x707070,
            default => 0
        };
    }
}
