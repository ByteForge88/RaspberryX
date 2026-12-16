<?php

declare(strict_types=1);

namespace raspberry\block;

use raspberry\Server;

use raspberry\block\entity\BlockEntityFactory;
use raspberry\block\entity\Skull;

use raspberry\item\Item;
use raspberry\item\ItemIds;
use raspberry\item\ToolInfo;
use raspberry\item\enchantment\Enchantment;

use JsonException;

use function array_any;
use function array_key_exists;
use function count;
use function decbin;
use function max;
use function min;
use function mt_getrandmax;
use function mt_rand;
use function preg_match;
use function str_ends_with;
use function str_replace;
use function substr;
use function substr_count;

class BlockLoot{

    private const string SILK_TOUCH = '/^minecraft:(\w*_ore|\w*glass(_pane)?|ice|packed_ice|blue_ice|brittle_ice|grass_block|grass_path|hanging_roots|mycelium|podzol|crimson_nylium|warped_nylium|' .
    '\w+_leaves(_flowered)?|bookshelf|chiseled_bookshelf|glowstone|sea_lantern|melon_block|clay|gravel|gilded_blackstone|snow|stone|deepslate|campfire|soul_campfire|ender_chest|' .
    'brown_mushroom_block|red_mushroom_block|mushroom_stem|creaking_heart|sculk(_sensor|_catalyst|_shrieker|_vein)?|calibrated_sculk_sensor|amethyst_cluster|' .
    '\w+_coral(_(wall_)?fan|_block)?|weeping_vines|twisting_vines|pale_hanging_moss|bush|(short|tall)_dry_grass|' .
    '(small|medium|large)_amethyst_bud)$/D';

    private const string SHEARS = '/^minecraft:(\w+_leaves(_flowered)?|short_grass|fern|deadbush|vine|web|hanging_roots|small_dripleaf_block|nether_sprouts|pale_hanging_moss|bush|(short|tall)_dry_grass)$/D';

    private const string ORES = '/^minecraft:\w*_ore$/D';

    private const array UNIFORM_BONUS = [
        ItemIds::REDSTONE => null,
        ItemIds::GLOWSTONE_DUST => 4,
        ItemIds::MELON_SLICE => 9,
        ItemIds::NETHER_WART => null,
        ItemIds::SWEET_BERRIES => null
    ];

    private const array CROPS = [
        "minecraft:wheat" => ItemIds::WHEAT_SEEDS,
        "minecraft:carrots" => ItemIds::CARROT,
        "minecraft:potatoes" => ItemIds::POTATO,
        "minecraft:beetroot" => ItemIds::BEETROOT_SEEDS
    ];

    private const float CROP_BONUS_CHANCE = 0.5714286;

    /** flint from gravel and gold nuggets from gilded blackstone */
    private const array FORTUNE_CHANCES = [0.1, 0.14285715, 0.25, 1.0];

    private const array LEAF_CHANCES = [
        "0.05" => [0.05, 0.0625, 0.083333336, 0.1],
        "0.025" => [0.025, 0.027777778, 0.03125, 0.041666668, 0.1],
        "0.02" => [0.02, 0.025, 0.033333335, 0.1],
        "0.005" => [0.005, 0.0055555557, 0.00625, 0.008333334, 0.025]
    ];

    private function __construct(){
    }

    /**
     * @return list<Item>
     * @throws JsonException
     */
    public static function getDrops(BlockState $block, Item $tool, bool $anyTool = false) : array{
        $name = $block->getName();
        $info = BlockBreakInfo::get($name);

        if(!$anyTool && !$info->canHarvest($tool)){
            return [];
        }

        $customDrops = $info->getCustomDrops();

        if($customDrops !== null){
            return $customDrops;
        }

        $toolType = ToolInfo::getType($tool->getId());
        $silkTouch = $tool->getEnchantmentLevel(Enchantment::SILK_TOUCH) > 0;
        $fortune = $tool->getEnchantmentLevel(Enchantment::FORTUNE);

        if($silkTouch){
            if(InfestedBlocks::isInfested($block)){
                return [new Item(InfestedBlocks::toHost($block)->getName())];
            }

            $self = match($name){
                BlockIds::SNOW_LAYER => $block->getProperty(BlockProperties::HEIGHT) === 7 ?
                    new Item(ItemIds::SNOW) : new Item(ItemIds::SNOW_LAYER, $block->getProperty(BlockProperties::HEIGHT) + 1),
                BlockIds::TURTLE_EGG => new Item(ItemIds::TURTLE_EGG, match($block->getProperty(BlockProperties::TURTLE_EGG_COUNT)){
                    "two_egg" => 2,
                    "three_egg" => 3,
                    "four_egg" => 4,
                    default => 1
                }),
                BlockIds::BEEHIVE, BlockIds::BEE_NEST => self::hiveItem($block),
                BlockIds::SCULK_VEIN => self::multifaceItem($block),
                default => preg_match(self::SILK_TOUCH, $name) === 1 ? self::itemOf($name) : null
            };

            if($self !== null){
                return $self->getCount() > 0 ? [$self] : [];
            }
        }

        if($toolType === "shears"){
            $self = match($name){
                BlockIds::TALL_GRASS => new Item(ItemIds::SHORT_GRASS, 2),
                BlockIds::LARGE_FERN => new Item(ItemIds::FERN, 2),
                BlockIds::SEAGRASS => new Item(ItemIds::SEAGRASS, $block->getProperty(BlockProperties::SEA_GRASS_TYPE) === "default" ? 1 : 2),
                BlockIds::GLOW_LICHEN => self::multifaceItem($block),
                default => preg_match(self::SHEARS, $name) === 1 ? self::itemOf($name) : null
            };

            if($self !== null){
                return $self->getCount() > 0 ? [$self] : [];
            }
        }

        if(!$anyTool && $name === BlockIds::WEB && $toolType !== "sword"){
            return [];
        }

        if($name === BlockIds::AMETHYST_CLUSTER){
            $count = $toolType === "pickaxe" ? 4 * self::oreMultiplier($fortune) : 2;
            return [new Item(ItemIds::AMETHYST_SHARD, $count)];
        }

        if($name === BlockIds::DECORATED_POT && !$silkTouch && $toolType !== null && $toolType !== "shears"){
            return [new Item(ItemIds::BRICK, 4)];
        }

        if($fortune > 0 && ($name === BlockIds::TWISTING_VINES || $name === BlockIds::WEEPING_VINES)){
            return $fortune >= 3 || mt_rand() / mt_getrandmax() < (3 + 2 * $fortune) / 9 ? [new Item($name)] : [];
        }

        if($name === BlockIds::GRAVEL || $name === BlockIds::GILDED_BLACKSTONE){
            $chance = self::FORTUNE_CHANCES[min($fortune, 3)];

            if($chance === 1.0 || mt_rand() / mt_getrandmax() < $chance){
                return [$name === BlockIds::GRAVEL ? new Item(ItemIds::FLINT) : new Item(ItemIds::GOLD_NUGGET, mt_rand(2, 5))];
            }

            return [new Item($name)];
        }

        if($name === BlockIds::MELON_BLOCK){
            return [self::uniformBonus(new Item(ItemIds::MELON_SLICE, mt_rand(3, 7)), $fortune)];
        }

        if($fortune > 0 && preg_match('/_leaves(_flowered)?$/D', $name) === 1){
            return self::rollLeaves($info, $fortune);
        }

        $drops = $info->getDrops($block, $tool, anyTool: true);

        if($fortune <= 0){
            return $drops;
        }

        $ore = preg_match(self::ORES, $name) === 1;

        foreach($drops as $index => $drop){
            $id = $drop->getId();

            if($ore && $id !== ItemIds::REDSTONE){
                $drops[$index] = $drop->setCount($drop->getCount() * self::oreMultiplier($fortune));
            }elseif($id === ItemIds::RESIN_CLUMP && $name === BlockIds::CREAKING_HEART){
                $drops[$index] = $drop->setCount($drop->getCount() + mt_rand(0, $fortune));
            }elseif(array_key_exists($id, self::UNIFORM_BONUS) &&
                ($id !== ItemIds::REDSTONE || $ore) &&
                ($id !== ItemIds::NETHER_WART || $block->getProperty(BlockProperties::AGE) === 3)){
                $drops[$index] = self::uniformBonus($drop, $fortune);
            }
        }

        $bonus = self::CROPS[$name] ?? null;

        if($bonus !== null && $block->hasProperty(BlockProperties::GROWTH) && (int) $block->getProperty(BlockProperties::GROWTH) >= 7 &&
            !array_any($info->getDropEntries(), static fn(array $entry) : bool => isset($entry["binomial"]))){
            $extra = 0;

            for($i = 0; $i < $fortune; ++$i){
                $extra += mt_rand() / mt_getrandmax() < self::CROP_BONUS_CHANCE ? 1 : 0;
            }

            if($extra > 0){
                $drops[] = new Item($bonus, $extra);
            }
        }

        return $drops;
    }

    /**
     * @return list<Item>
     */
    public static function getWaterDrops(BlockState $block) : array{
        $name = $block->getName();

        if($name === BlockIds::SNOW_LAYER || $name === BlockIds::CHORUS_FLOWER || Coral::canWaterlog($name)){
            return [];
        }

        return BlockBreakInfo::get($name)->getDrops($block, Item::air());
    }

    /**
     * The probability that each item from this block survives explosion decay.
     */
    public static function getExplosionDropChance(BlockState $block, float $chance) : float{
        if($chance >= 1.0){
            return 1.0;
        }

        $name = $block->getName();

        return match(true){
            $name === BlockIds::BARREL, Skull::isSkull($name) => $chance,
            $name === BlockIds::WHEAT, $name === BlockIds::CARROTS, $name === BlockIds::POTATOES, $name === BlockIds::BEETROOT,
            $name === BlockIds::TORCHFLOWER_CROP, $name === BlockIds::PITCHER_CROP,
            $name === BlockIds::BEEHIVE, $name === BlockIds::BELL, BlockEntityFactory::getSaveId($name) !== null => 1.0,
            $name === BlockIds::AMETHYST_CLUSTER, $name === BlockIds::GLOWSTONE, $name === BlockIds::GRAVEL,
            $name === BlockIds::GILDED_BLACKSTONE, $name === BlockIds::SNOW,
            preg_match(self::ORES, $name) === 1 && !str_ends_with($name, "redstone_ore") => $chance * $chance,
            default => $chance
        };
    }

    private static function oreMultiplier(int $fortune) : int{
        return $fortune === 0 ? 1 : max(0, mt_rand(0, $fortune + 1) - 1) + 1;
    }

    private static function multifaceItem(BlockState $block) : Item{
        return new Item($block->getName(), substr_count(decbin($block->getProperty(BlockProperties::MULTI_FACE_DIRECTION_BITS)), "1"));
    }

    private static function hiveItem(BlockState $block) : Item{
        $item = new Item($block->getName());
        $honey = (int) $block->getProperty(BlockProperties::HONEY_LEVEL);

        if($honey > 0){
            $item->getExtraTags()->setInt("HoneyLevel", $honey);
        }

        return $item;
    }

    private static function uniformBonus(Item $drop, int $fortune) : Item{
        $limit = self::UNIFORM_BONUS[$drop->getId()];
        $count = $drop->getCount() + mt_rand(0, $fortune);

        return $drop->setCount($limit === null ? $count : min($limit, $count));
    }

    /**
     * @return list<Item>
     */
    private static function rollLeaves(BlockBreakInfo $info, int $fortune) : array{
        $drops = [];

        foreach($info->getDropEntries() as $entry){
            $chance = $entry["chance"] ?? 1.0;
            $table = self::LEAF_CHANCES[(string) $chance] ?? null;

            if($table !== null){
                $chance = $table[min($fortune, count($table) - 1)];
            }

            if(mt_rand() / mt_getrandmax() < $chance){
                $drops[] = new Item($entry["item"], mt_rand($entry["min"], $entry["max"]));
            }
        }

        return $drops;
    }

    private static function itemOf(string $blockName) : ?Item{
        $name = str_replace("minecraft:lit_", "minecraft:", $blockName);

        if(preg_match('/_coral_wall_fan$/D', $name) === 1){
            $name = substr($name, 0, -9) . "_fan";
        }

        return Server::getInstance()->getItemTypeDictionary()->getRuntimeId($name) !== null ? new Item($name) : null;
    }
}