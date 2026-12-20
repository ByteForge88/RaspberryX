<?php

declare(strict_types=1);

namespace raspberry\block;

use raspberry\math\Facing;

use function preg_match;
use function str_ends_with;

class BlockCollision{

    /**
     * collision boxes use thirty-seconds of a block
     */
    public const int BOX_SCALE = 32;

    //since we aren't using objects for blocks/items, but it still faster than pocketmine
    private const string PASSABLE = '/^minecraft:(' .
    'air|water|flowing_water|lava|flowing_lava|bubble_column|fire|soul_fire|portal|end_portal|trip_wire|structure_void|light_block_\d+|powder_snow|web|' .
    '\w+_sapling|(short|tall)_(dry_)?grass|large_fern|fern|deadbush|bush|firefly_bush|seagrass|kelp|reeds|vine|weeping_vines|twisting_vines|cave_vines\w*|' .
    'glow_lichen|sculk_vein|hanging_roots|spore_blossom|(crimson|warped)_(roots|fungus)|nether_sprouts|(brown|red)_mushroom|' .
    'wheat|carrots|potatoes|beetroot|(melon|pumpkin)_stem|nether_wart|sweet_berry_bush|(torchflower|pitcher)_crop|' .
    '(golden_)?dandelion|poppy|blue_orchid|allium|azure_bluet|\w+_tulip|oxeye_daisy|cornflower|lily_of_the_valley|wither_rose|torchflower|' .
    'sunflower|lilac|rose_bush|peony|pitcher_plant|pink_petals|wildflowers|leaf_litter|(open|closed)_eyeblossom|cactus_flower|small_dripleaf_block|frog_spawn|' .
    '(dead_)?\w+_coral(_wall)?(_fan)?|\w*torch(_\w+)?|\w+_button|\w+_pressure_plate|\w*_sign|\w*_banner|\w*carpet|\w*rail|' .
    'redstone_wire|lever|tripwire_hook|ladder|snow_layer' .
    ')$/D';

    /**
     * solid blocks that are not full, see-through cubes: a head inside them does not suffocate, and they do not block a chest lid
     */
    private const string NOT_FULL = '/^minecraft:(' .
    '\w*glass(_pane)?|\w*leaves(_flowered)?|\w+_slab|\w*stairs|\w*fence(_gate)?|\w*_wall|\w*door|\w*trapdoor|\w*bars|\w*chain|' .
    '\w*chest|\w*shulker_box|\w*bed|\w*cake|\w*anvil|\w*lantern|cauldron|hopper|brewing_stand|enchanting_table|end_rod|\w*lightning_rod|' .
    'flower_pot|\w+_skull|\w+_head|bell|\w*campfire|daylight_detector(_inverted)?|conduit|beacon|ice|frosted_ice|slime|honey_block|scaffolding|' .
    'cactus|chorus_\w+|grindstone|stonecutter_block|lectern|composter|\w*amethyst_(bud|cluster)|pointed_dripstone|\w*azalea|big_dripleaf|waterlily|' .
    'bamboo|sea_pickle|turtle_egg|sniffer_egg|(glow_)?frame|heavy_core|decorated_pot|mob_spawner|trial_spawner|vault|\w*copper_grate|' .
    'piston_arm_collision|sticky_piston_arm_collision|moving_block|end_portal_frame|dragon_egg|\w*candle|\w+_shelf|crafter|' .
    '(powered|unpowered)_(repeater|comparator)|\w*_hanging_sign|frog_spawn|mangrove_roots|\w*copper_golem_statue|creaking_heart' .
    ')$/D';

    /** @var array<string, bool> */
    private static array $cache = [];

    /** @var array<string, bool> */
    private static array $fullCache = [];

    private function __construct(){
    }

    public static function isSolid(BlockState $block) : bool{
        $name = $block->getName();
        return self::$cache[$name] ??= preg_match(self::PASSABLE, $name) !== 1;
    }

    public static function isDoubleSlab(string $name) : bool{
        return str_ends_with($name, "_double_slab") || str_ends_with($name, "double_cut_copper_slab");
    }

    public static function isPane(BlockState $block) : bool{
        $name = $block->getName();

        return $block->hasProperty(BlockProperties::MINECRAFT_CONNECTION_NORTH) &&
            (str_ends_with($name, "_bars") || str_ends_with($name, "glass_pane"));
    }

    /**
     * Whether the block is a full cube you cannot see through: a player whose head is in one
     * suffocates, and one above a chest keeps its lid shut.
     */
    public static function isFullCube(BlockState $block) : bool{
        $name = $block->getName();
        return self::$fullCache[$name] ??= self::isSolid($block) && (self::isDoubleSlab($name) || preg_match(self::NOT_FULL, $name) !== 1);
    }

    /**
     * Collision boxes in local coordinates. Null uses the caller's usual block shape.
     *
     * @return list<array{int, int, int, int, int, int}>|null
     */
    public static function getBoxes(BlockState $block) : ?array{
        $name = $block->getName();

        if($name === BlockIds::WATERLILY){
            return [[2, 0, 2, 30, 3, 30]];
        }

        if(Pistons::isHead($name)){
            return self::getPistonHeadBoxes(Pistons::getFacing($block));
        }

        if(str_ends_with($name, "fence_gate") && $block->hasProperty(BlockProperties::OPEN_BIT) && $block->hasProperty(BlockProperties::MINECRAFT_CARDINAL_DIRECTION)){
            if($block->getProperty(BlockProperties::OPEN_BIT) === true){
                return [];
            }

            $facing = Facing::fromName($block->getProperty(BlockProperties::MINECRAFT_CARDINAL_DIRECTION));
            return Facing::axis($facing) === "z" ? [[0, 0, 12, 32, 48, 20]] : [[12, 0, 0, 20, 48, 32]];
        }

        $height = 48;
        $pane = self::isPane($block);

        if($block->hasProperty(BlockProperties::WALL_POST_BIT)){
            $boxes = $block->getProperty(BlockProperties::WALL_POST_BIT) ? [[8, 0, 8, 24, 48, 24]] : [];
            $min = 10;
            $max = 22;
            $north = $block->getProperty(BlockProperties::WALL_CONNECTION_TYPE_NORTH) !== "none";
            $south = $block->getProperty(BlockProperties::WALL_CONNECTION_TYPE_SOUTH) !== "none";
            $west = $block->getProperty(BlockProperties::WALL_CONNECTION_TYPE_WEST) !== "none";
            $east = $block->getProperty(BlockProperties::WALL_CONNECTION_TYPE_EAST) !== "none";
        }elseif($pane || (str_ends_with($name, "_fence") && $block->hasProperty(BlockProperties::MINECRAFT_CONNECTION_NORTH))){
            $height = $pane ? 32 : 48;
            $min = $pane ? 14 : 12;
            $max = 32 - $min;
            $boxes = [[$min, 0, $min, $max, $height, $max]];
            $north = $block->getProperty(BlockProperties::MINECRAFT_CONNECTION_NORTH);
            $south = $block->getProperty(BlockProperties::MINECRAFT_CONNECTION_SOUTH);
            $west = $block->getProperty(BlockProperties::MINECRAFT_CONNECTION_WEST);
            $east = $block->getProperty(BlockProperties::MINECRAFT_CONNECTION_EAST);
        }else{
            return null;
        }

        $start = $min;
        $end = $max;

        if($pane && ($north || $south || $west || $east)){
            $boxes = [];
            $start = $end = 16;
        }

        if($north || $south){
            $boxes[] = [$min, 0, $north ? 0 : $start, $max, $height, $south ? 32 : $end];
        }

        if($west || $east){
            $boxes[] = [$west ? 0 : $start, 0, $min, $east ? 32 : $end, $height, $max];
        }

        return $boxes !== [] ? $boxes : [[8, 0, 8, 24, 48, 24]];
    }

    /**
     * @return list<array{int, int, int, int, int, int}>
     * @internal
     */
    public static function getPistonHeadBoxes(int $facing) : array{
        $axis = match(Facing::axis($facing)){
            "x" => 0,
            "y" => 1,
            "z" => 2
        };
        $forward = Facing::offset($facing)[$axis] > 0;
        $plate = [0, 0, 0, 32, 32, 32];
        $rod = [12, 12, 12, 20, 20, 20];
        $plate[$forward ? $axis : $axis + 3] = $forward ? 24 : 8;
        $rod[$axis] = $forward ? 0 : 8;
        $rod[$axis + 3] = $forward ? 24 : 32;
        return [$plate, $rod];
    }
}