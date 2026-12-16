<?php

declare(strict_types=1);

namespace raspberry\world\liquid;

use raspberry\Server;

use raspberry\block\BlockCollision;
use raspberry\block\BlockIds;
use raspberry\block\BlockLoot;
use raspberry\block\BlockOrientation;
use raspberry\block\BlockProperties;
use raspberry\block\BlockState;
use raspberry\block\BlockStateIds;
use raspberry\block\BlockStateRegistry;
use raspberry\block\Coral;
use raspberry\block\Rails;
use raspberry\block\entity\Skull;
use raspberry\block\growth\Leaves;

use raspberry\math\Facing;
use raspberry\math\Vector3;

use raspberry\native\Native;

use raspberry\network\mcpe\protocol\LevelEventPacket;
use raspberry\network\mcpe\protocol\types\LevelEvent;

use raspberry\world\Chunk;
use raspberry\world\GameRules;
use raspberry\world\World;

use FFI;
use FFI\CData;

use function count;
use function in_array;
use function mt_rand;
use function preg_match;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function substr;
use function unpack;

class LiquidEngine{

    //what a block is to a liquid, as native/src/liquid.rs numbers them
    private const int EMPTY = 0;
    private const int FLOODABLE = 1;
    private const int WATER = 3;
    private const int FLOWING_WATER = 4;
    private const int LAVA = 5;
    private const int FLOWING_LAVA = 6;
    private const int WATERY = 7;
    private const int BUBBLE_COLUMN = 8;
    private const int CONCRETE_POWDER = 9;
    private const int SOUL_SAND = 10;
    private const int MAGMA = 11;
    private const int SOUL_SOIL = 12;
    private const int BLUE_ICE = 13;
    private const int WATERLOGGABLE = 14;
    private const int CORAL_BLOCK = 15;
    private const int SEA_PICKLE = 16;

    private const int WATERLOGS_FROM_ABOVE = 1 << 6;
    private const int WASHES_AWAY_WHEN_DRY = 1 << 7;
    private const int WATERLOGS_FROM_FLOW = 1 << 8;

    private const int DROPS = 1;
    private const int FIZZ = 2;
    private const int SECONDARY_LAYER = 4;

    private const array KINDS = [
        BlockIds::AIR => self::EMPTY,
        BlockIds::WATER => self::WATER,
        BlockIds::FLOWING_WATER => self::FLOWING_WATER,
        BlockIds::LAVA => self::LAVA,
        BlockIds::FLOWING_LAVA => self::FLOWING_LAVA,
        BlockIds::KELP => self::WATERY,
        BlockIds::SEAGRASS => self::WATERY,
        BlockIds::BUBBLE_COLUMN => self::BUBBLE_COLUMN,
        BlockIds::SEA_PICKLE => self::SEA_PICKLE,
        "minecraft:soul_sand" => self::SOUL_SAND,
        "minecraft:magma" => self::MAGMA,
        "minecraft:soul_soil" => self::SOUL_SOIL,
        "minecraft:blue_ice" => self::BLUE_ICE
    ];

    private const string KEEPS_OUT = '/^minecraft:(reeds|portal|end_portal|end_gateway|structure_void|light_block_\d+|powder_snow|' .
    'frog_spawn|underwater_torch)$/D';

    private static bool $taught = false;

    private World $world;

    private FFI $ffi;

    private int $handle;

    private CData $current;

    private bool $applying = false;

    private bool $closed = false;

    public function __construct(World $world){
        self::teach(Server::getInstance()->getBlockStateRegistry());

        $this->world = $world;
        $this->ffi = Native::get();
        $this->handle = $this->ffi->rx_liquid_new_for_dimension($world->getDimension()->value);
        $this->current = $this->ffi->new("double[3]");
    }

    private static function teach(BlockStateRegistry $registry) : void{
        if(self::$taught){
            return;
        }

        $entries = [];

        foreach($registry->getBlockNames() as $name){
            $kind = self::KINDS[$name] ?? null;
            $extra = 0;

            if($kind === null && str_ends_with($name, "_concrete_powder") && $registry->isRegistered(substr($name, 0, -7))){
                $kind = self::CONCRETE_POWDER;
                $extra = BlockStateIds::get($registry->getDefaultState(substr($name, 0, -7)));
            }

            if($kind === null){
                $default = $registry->getDefaultState($name);

                if(Coral::isLivingBlock($name)){
                    $kind = self::CORAL_BLOCK;
                    $extra = BlockStateIds::get(Coral::dead($default));
                }elseif(self::canWaterlog($default)){
                    $kind = self::WATERLOGGABLE;
                }elseif(BlockCollision::isSolid($default) || preg_match(self::KEEPS_OUT, $name) === 1){
                    continue;
                }else{
                    $kind = self::FLOODABLE;
                }
            }

            $waterFlags = match(true){
                $name === BlockIds::BIG_DRIPLEAF, $name === BlockIds::SMALL_DRIPLEAF_BLOCK => self::WATERLOGS_FROM_ABOVE,
                $name === BlockIds::TRIP_WIRE, $name === BlockIds::TRIPWIRE_HOOK, $name === BlockIds::FROG_SPAWN,
                str_starts_with($name, "minecraft:light_block_") => self::WATERLOGS_FROM_FLOW,
                Coral::canWaterlog($name), Skull::isSkull($name),
                $name === BlockIds::AZALEA, $name === BlockIds::FLOWERING_AZALEA,
                $name === BlockIds::LEAF_LITTER, $name === BlockIds::PINK_PETALS, $name === BlockIds::WILDFLOWERS,
                $name === BlockIds::UNDERWATER_TORCH, $name === BlockIds::DEADBUSH, $name === BlockIds::VINE,
                str_starts_with($name, "minecraft:") && str_ends_with($name, "_carpet") => self::WASHES_AWAY_WHEN_DRY,
                default => 0
            };

            foreach($registry->getAllStates($name) as $state){
                $stateExtra = match($kind){
                    self::WATERLOGGABLE => self::waterBlockedFaces($state) | $waterFlags,
                    self::SEA_PICKLE => BlockStateIds::get($state->withProperty(BlockProperties::DEAD_BIT, !$state->getProperty(BlockProperties::DEAD_BIT))),
                    default => $extra
                };
                $entries[] = [BlockStateIds::get($state), $kind, self::levelOf($state, $kind), $stateExtra];
            }
        }

        $count = count($entries);
        $ffi = Native::get();
        $states = $ffi->new("uint32_t[{$count}]");
        $kinds = $ffi->new("uint8_t[{$count}]");
        $levels = $ffi->new("uint8_t[{$count}]");
        $extras = $ffi->new("uint32_t[{$count}]");

        foreach($entries as $i => [$id, $kind, $level, $extra]){
            $states[$i] = $id;
            $kinds[$i] = $kind;
            $levels[$i] = $level;
            $extras[$i] = $extra;
        }

        $results = $ffi->new("uint32_t[5]");

        foreach([BlockIds::STONE, BlockIds::COBBLESTONE, BlockIds::OBSIDIAN, "minecraft:basalt", BlockIds::AIR] as $i => $name){
            $results[$i] = BlockStateIds::get($registry->getDefaultState($name));
        }

        $ffi->rx_liquid_blocks($states, $kinds, $levels, $extras, $count, $results);
        self::$taught = true;
    }

    public static function canReplace(BlockState $block) : bool{
        $name = $block->getName();
        $kind = self::KINDS[$name] ?? null;

        if($kind !== null){
            return $kind === self::EMPTY || $kind === self::WATER || $kind === self::FLOWING_WATER || $kind === self::LAVA || $kind === self::FLOWING_LAVA;
        }

        return !self::canWaterlog($block) && !BlockCollision::isSolid($block) && preg_match(self::KEEPS_OUT, $name) !== 1;
    }

    public static function isWater(BlockState $block) : bool{
        return $block->getName() === BlockIds::WATER || $block->getName() === BlockIds::FLOWING_WATER;
    }

    public static function isWaterSource(BlockState $block) : bool{
        return self::isWater($block) && $block->getProperty(BlockProperties::LIQUID_DEPTH) === 0;
    }

    public static function canWaterlog(BlockState $block) : bool{
        return self::waterBlockedFaces($block) !== null;
    }

    /**
     * The sides water cannot flow out of, as a bit per face. Null for other blocks.
     */
    private static function waterBlockedFaces(BlockState $block) : ?int{
        $name = $block->getName();

        if(str_ends_with($name, "_slab") && !BlockCollision::isDoubleSlab($name)){
            return 1 << ($block->getProperty(BlockProperties::MINECRAFT_VERTICAL_HALF) === "top" ? Facing::UP : Facing::DOWN);
        }

        if(str_ends_with($name, "_stairs")){
            $back = BlockOrientation::fromWeirdoDirection((int) $block->getProperty(BlockProperties::WEIRDO_DIRECTION));
            $base = $block->getProperty(BlockProperties::UPSIDE_DOWN_BIT) === true ? Facing::UP : Facing::DOWN;
            return (1 << $base) | (1 << $back);
        }

        if($name === BlockIds::MUDDY_MANGROVE_ROOTS){
            return null;
        }

        //doors, gates and trapdoors let water out the same sides whether open or closed
        return in_array($name, [BlockIds::LADDER, BlockIds::IRON_BARS, BlockIds::IRON_CHAIN, BlockIds::LANTERN, BlockIds::SOUL_LANTERN,
            BlockIds::SEA_PICKLE, BlockIds::DAYLIGHT_DETECTOR, BlockIds::DAYLIGHT_DETECTOR_INVERTED, BlockIds::COMPOSTER,
            BlockIds::BEACON, BlockIds::END_PORTAL_FRAME, BlockIds::ANVIL, BlockIds::CHIPPED_ANVIL, BlockIds::DAMAGED_ANVIL,
            BlockIds::PISTON, BlockIds::STICKY_PISTON, BlockIds::PISTON_ARM_COLLISION, BlockIds::STICKY_PISTON_ARM_COLLISION,
            BlockIds::AZALEA, BlockIds::FLOWERING_AZALEA, BlockIds::CACTUS, BlockIds::COCOA, BlockIds::DEADBUSH,
            BlockIds::LEAF_LITTER, BlockIds::PINK_PETALS, BlockIds::WILDFLOWERS, BlockIds::RESIN_CLUMP, BlockIds::FROG_SPAWN,
            BlockIds::TRIP_WIRE, BlockIds::TRIPWIRE_HOOK, BlockIds::WEB, BlockIds::UNDERWATER_TORCH, BlockIds::TURTLE_EGG,
            BlockIds::DRAGON_EGG, BlockIds::DRIED_GHAST, BlockIds::MOB_SPAWNER, BlockIds::TRIAL_SPAWNER,
            BlockIds::ICE_CRYSTAL, BlockIds::ICICLE, BlockIds::SULFUR_SPIKE, BlockIds::BARRIER, BlockIds::BORDER_BLOCK,
            BlockIds::CAMERA, BlockIds::JIGSAW, BlockIds::KELP, BlockIds::SEAGRASS], true) ||
            preg_match('/^minecraft:(?:\w+_shelf|light_block_(?:[0-9]|1[0-5])|(?:waxed_)?(?:(?:exposed|weathered|oxidized)_)?copper_golem_statue)$/D', $name) === 1 ||
            Rails::isRail($name) || Leaves::isLeaves($name) || Coral::canWaterlog($name) || Skull::isSkull($name) ||
            preg_match('/(?:_fence|_wall|fence_gate|trapdoor|_door|_sign|glass_pane|copper_(?:bars|chain|lantern|grate)|chest|lightning_rod|campfire|candle|bell|decorated_pot|pointed_dripstone|' .
                '_carpet|scaffolding|end_rod|_pressure_plate|_button|lever|_repeater|_comparator|hopper|shulker_box|' .
                'hanging_roots|mangrove_roots|mangrove_propagule|glow_lichen|sculk_vein|vine|big_dripleaf|small_dripleaf_block|' .
                'amethyst_cluster|(?:small|medium|large)_amethyst_bud|(?:calibrated_)?sculk_sensor|sculk_shrieker|heavy_core|conduit|' .
                'cake|(?:\w+_)?candle_cake|standing_banner|wall_banner|flower_pot|brewing_stand|grindstone|stonecutter_block|lectern|' .
                'enchanting_table|bed|frame|glow_frame)$/D', $name) === 1 ? 0 : null;
    }

    private static function levelOf(BlockState $state, int $kind) : int{
        return match($kind){
            self::WATER, self::FLOWING_WATER, self::LAVA, self::FLOWING_LAVA => $state->getProperty("liquid_depth"),
            self::BUBBLE_COLUMN => $state->getProperty("drag_down") === true ? 1 : 0,
            self::SEA_PICKLE => $state->getProperty(BlockProperties::DEAD_BIT) === true ? 1 : 0,
            default => 0
        };
    }

    public function close() : void{
        if(!$this->closed){
            $this->closed = true;
            $this->ffi->rx_liquid_free($this->handle);
        }
    }

    public function addChunk(Chunk $chunk) : void{
        $this->ffi->rx_liquid_add_chunk($this->handle, $chunk->getX(), $chunk->getZ(), $chunk->getHandle(), $this->world->getCurrentTick());
    }

    public function removeChunk(int $chunkX, int $chunkZ) : void{
        $this->ffi->rx_liquid_remove_chunk($this->handle, $chunkX, $chunkZ);
    }

    /**
     * @param list<array{int, int}> $chunks
     */
    public function setTickingChunks(array $chunks) : void{
        $count = count($chunks);

        if($count === 0){
            $this->ffi->rx_liquid_ticking($this->handle, null, 0);
            return;
        }

        $coords = $this->ffi->new("int32_t[" . ($count * 2) . "]");

        foreach($chunks as $index => [$chunkX, $chunkZ]){
            $coords[$index * 2] = $chunkX;
            $coords[$index * 2 + 1] = $chunkZ;
        }

        $this->ffi->rx_liquid_ticking($this->handle, $coords, $count);
    }

    public function onBlockChanged(int $x, int $y, int $z) : void{
        if(!$this->applying){
            $this->ffi->rx_liquid_changed($this->handle, $x, $y, $z, $this->world->getCurrentTick());
        }
    }

    public function getWaterCurrent(Vector3 $position, float $width, float $height) : ?Vector3{
        if($this->ffi->rx_liquid_water_current($this->handle, $position->x, $position->y, $position->z, $width, $height, $this->current) !== 1){
            return null;
        }

        return new Vector3($this->current[0], $this->current[1], $this->current[2]);
    }

    /**
     * @return array{motion: Vector3, lava: bool, buoyant: bool}|null
     */
    public function getLiquidCurrent(Vector3 $position, float $width, float $height) : ?array{
        $medium = $this->ffi->rx_liquid_entity_current($this->handle, $position->x, $position->y, $position->z, $width, $height, $this->current);

        return $medium === 0 ? null : [
            "motion" => new Vector3($this->current[0], $this->current[1], $this->current[2]),
            "lava" => $medium !== 1,
            "buoyant" => $medium !== 2
        ];
    }

    public function tick(int $currentTick) : void{
        $out = $this->ffi->new("char*");
        $length = $this->ffi->new("size_t");

        if($this->ffi->rx_liquid_tick_layers($this->handle, $currentTick, FFI::addr($out), FFI::addr($length)) !== 1){
            return;
        }

        $data = Native::take($out, $length->cdata);

        if($data === ""){
            return;
        }

        $this->applying = true;

        try{
            for($offset = 0, $size = strlen($data); $offset < $size; $offset += 17){
                $change = unpack("lx/ly/lz/Vstate/Cflags", $data, $offset);
                $this->apply($change["x"], $change["y"], $change["z"], BlockStateIds::fromId($change["state"]), $change["flags"]);
            }
        }finally{
            $this->applying = false;
        }
    }

    private function apply(int $x, int $y, int $z, BlockState $state, int $flags) : void{
        $world = $this->world;

        if(($flags & self::SECONDARY_LAYER) !== 0){
            $world->setSecondaryBlock($x, $y, $z, $state);
            return;
        }

        if(($flags & self::DROPS) !== 0 && $world->getGameRules()->getBool(GameRules::DO_TILE_DROPS)){
            foreach(BlockLoot::getWaterDrops($world->getBlock($x, $y, $z)) as $item){
                $world->dropItem(new Vector3($x + 0.5, $y + 0.5, $z + 0.5), $item);
            }
        }

        $world->setBlock($x, $y, $z, $state);

        if(($flags & self::FIZZ) !== 0){
            $world->broadcastPacket($x, $z, LevelEventPacket::create(LevelEvent::SOUND_FIZZ, $x + 0.5, $y + 0.5, $z + 0.5, mt_rand(0, 1000)));
            $world->broadcastPacket($x, $z, LevelEventPacket::create(LevelEvent::PARTICLES_FIZZ_EFFECT, $x + 0.5, $y + 0.5, $z + 0.5));
        }
    }
}