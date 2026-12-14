<?php

declare(strict_types=1);

namespace raspberry\block;

use raspberry\item\Item;
use raspberry\item\enchantment\Enchantment;

use function mt_rand;

class BlockExperience{

    private const array ORES = [
        "minecraft:coal_ore" => [0, 2],
        "minecraft:deepslate_coal_ore" => [0, 2],
        "minecraft:diamond_ore" => [3, 7],
        "minecraft:deepslate_diamond_ore" => [3, 7],
        "minecraft:emerald_ore" => [3, 7],
        "minecraft:deepslate_emerald_ore" => [3, 7],
        "minecraft:lapis_ore" => [2, 5],
        "minecraft:deepslate_lapis_ore" => [2, 5],
        "minecraft:redstone_ore" => [1, 4],
        "minecraft:lit_redstone_ore" => [1, 4],
        "minecraft:deepslate_redstone_ore" => [1, 4],
        "minecraft:lit_deepslate_redstone_ore" => [1, 4],
        "minecraft:quartz_ore" => [2, 5],
        "minecraft:nether_gold_ore" => [0, 1]
    ];

    private const array SCULK = [
        BlockIds::SCULK => 1,
        BlockIds::SCULK_SENSOR => 5,
        BlockIds::CALIBRATED_SCULK_SENSOR => 5,
        BlockIds::SCULK_SHRIEKER => 5,
        BlockIds::SCULK_CATALYST => 5
    ];

    private function __construct(){
    }

    public static function get(BlockState $block, Item $tool, bool $harvested) : int{
        $name = $block->getName();

        if($name === BlockIds::MOB_SPAWNER){
            return BlockBreakInfo::get($name)->canHarvest($tool) ? 15 + mt_rand(0, 14) + mt_rand(0, 14) : 0;
        }

        if($tool->getEnchantmentLevel(Enchantment::SILK_TOUCH) > 0){
            return 0;
        }

        $customXp = BlockBreakInfo::get($name)->getCustomXp();

        if($customXp !== null){
            return $customXp;
        }

        if(isset(self::SCULK[$name])){
            return self::SCULK[$name];
        }

        $range = self::ORES[$name] ?? null;

        return $range === null || !$harvested ? 0 : mt_rand($range[0], $range[1]);
    }
}