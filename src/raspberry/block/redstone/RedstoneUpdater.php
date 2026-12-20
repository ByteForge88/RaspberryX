<?php

declare(strict_types=1);

namespace raspberry\block\redstone;

use raspberry\Server;

use raspberry\block\TNT;
use raspberry\block\Rails;
use raspberry\block\RailTrack;
use raspberry\block\Pistons;
use raspberry\block\RedstoneOre;
use raspberry\block\Tripwire;
use raspberry\block\LightningRods;
use raspberry\block\NoteBlocks;
use raspberry\block\Bells;
use raspberry\block\BlockIds;
use raspberry\block\BlockState;
use raspberry\block\BlockStateIds;
use raspberry\block\BlockCollision;
use raspberry\block\BlockProperties;
use raspberry\block\BlockSupport;
use raspberry\block\entity\Crafter;
use raspberry\block\entity\Dispenser;
use raspberry\block\entity\Comparator;
use raspberry\block\entity\BlockEntityFactory;
use raspberry\block\entity\ItemFrame;

use raspberry\entity\Entity;
use raspberry\entity\Living;
use raspberry\entity\object\ItemEntity;
use raspberry\entity\object\ThrownPotion;
use raspberry\entity\projectile\Projectile;

use raspberry\math\Facing;
use raspberry\math\Vector3;

use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use raspberry\player\GameMode;
use raspberry\player\Player;

use raspberry\world\World;
use raspberry\world\Chunk;

use function array_fill;
use function array_filter;
use function array_key_first;
use function array_pop;
use function array_values;
use function ceil;
use function count;
use function floor;
use function is_int;
use function max;
use function min;
use function preg_match;
use function preg_replace;
use function round;
use function sqrt;
use function cos;
use function str_contains;
use function str_ends_with;

use const M_PI;

class RedstoneUpdater{

    /** updates handled in one go at most, so a runaway machine cannot hang the server */
    private const int MAX_UPDATES = 100000;

    /** pieces of wire one network update looks at */
    private const int MAX_WIRES = 4096;

    private const int TORCH_DELAY = 2;
    private const int COMPARATOR_DELAY = 2;
    private const int OBSERVER_DELAY = 2;
    private const int LAMP_OFF_DELAY = 4;
    private const int DISPENSER_DELAY = 4;
    private const int LECTERN_PULSE = 2;
    private const int PISTON_REDSTONE_TICKS = 2;
    private const int TARGET_TICKS = 8;
    private const int TARGET_ARROW_TICKS = 20;
    private const float TARGET_DISTANCE_MULTIPLIER = 1.5;

    /** a torch that turns off this many times within TORCH_BURNOUT_TICKS stays off for a while */
    private const int TORCH_BURNOUT_COUNT = 8;
    private const int TORCH_BURNOUT_TICKS = 60;
    private const int TORCH_BURNOUT_COOLDOWN = 160;

    /** How often a pressed plate checks whether it can release. */
    private const int PLATE_DELAY = 20;
    private const int WEIGHTED_PLATE_DELAY = 10;
    private const float PROJECTILE_PLATE_HEIGHT = 0.25;

    /** daylight sensors look at the sky this often */
    private const int DAYLIGHT_TICKS = 20;

    private const array WIRE_SIDES = [
        Facing::NORTH => BlockProperties::REDSTONE_NORTH,
        Facing::SOUTH => BlockProperties::REDSTONE_SOUTH,
        Facing::WEST => BlockProperties::REDSTONE_WEST,
        Facing::EAST => BlockProperties::REDSTONE_EAST
    ];

    /** blocks whose change can change the power of blocks two away */
    private const string POWER_BLOCKS = '/^minecraft:(redstone_wire|redstone_block|(unlit_)?redstone_torch|lever|\w+_button|\w+_pressure_plate|(powered|unpowered)_(repeater|comparator)|observer|daylight_detector(_inverted)?|trapped_chest|lectern|end_portal_frame|(glow_)?frame|detector_rail|target|tripwire_hook|(waxed_)?((exposed|weathered|oxidized)_)?lightning_rod)$/D';

    private const string COPPER_BULB = '/^minecraft:(waxed_)?((exposed|weathered|oxidized)_)?copper_bulb$/D';

    private static ?BlockState $air = null;

    private World $world;

    private RedstoneSignal $signal;

    private Tripwire $tripwire;

    private LightningRods $lightningRods;

    /** @var array<string, array{int, int, int}> */
    private array $queue = [];

    private bool $running = false;

    /** @var array<string, true> */
    private array $settled = [];

    /** @var array<string, array{string, int}> */
    private array $scheduled = [];

    private int $nextTick = 0;

    /** @var array<string, bool> */
    private array $openablePowered = [];

    /** @var array<string, true> */
    private array $railsPowered = [];

    /** @var array<string, list<int>> */
    private array $torchOffs = [];

    /** @var array<string, array{int, int, int, int}> */
    private array $plates = [];

    /** @var array<string, int> */
    private array $targets = [];

    /** @var array<string, array<string, array{int, int, int}>> */
    private array $daylightDetectors = [];

    /** @var list<int>|null */
    private static ?array $daylightDetectorStates = null;

    public function __construct(World $world){
        $this->world = $world;
        $this->signal = new RedstoneSignal($world);
        $this->tripwire = new Tripwire($world, $this->signal, fn(int $x, int $y, int $z) => $this->schedule($x, $y, $z, Tripwire::HOOK_DELAY));
        $this->lightningRods = new LightningRods($world, fn(int $x, int $y, int $z) => $this->schedule($x, $y, $z, LightningRods::POWER_TICKS));
    }

    public static function air() : BlockState{
        return self::$air ??= Server::getInstance()->getBlockStateRegistry()->getDefaultState(BlockIds::AIR);
    }

    public function getSignal() : RedstoneSignal{
        return $this->signal;
    }

    /**
     * Called after a block changed.
     */
    public function onBlockChanged(int $x, int $y, int $z, BlockState $old, BlockState $new) : void{
        if(Pistons::isPiston($old->getName())){
            unset($this->scheduled[self::key($x, $y, $z)]);
        }

        Pistons::onBlockChanged($this->world, $x, $y, $z, $old, $new);
        $this->tripwire->onBlockChanged($x, $y, $z, $old, $new);
        $this->lightningRods->onBlockChanged($x, $y, $z, $old, $new);

        if($old->getName() !== $new->getName() && str_ends_with($old->getName(), "_pressure_plate")){
            unset($this->plates[self::key($x, $y, $z)]);
        }

        if($old->getName() !== $new->getName() && Rails::isRail($new->getName())){
            (new RailTrack($this->world, $x, $y, $z, $new))->place($this->signal->getReceivedPower($x, $y, $z) > 0, true);
        }elseif($old->getName() === BlockIds::RAIL && $new->getName() !== BlockIds::RAIL){
            unset($this->railsPowered[self::key($x, $y, $z)]);
        }

        if($old->getName() === BlockIds::TARGET && $new->getName() !== BlockIds::TARGET){
            unset($this->targets[self::key($x, $y, $z)]);
        }

        $far = preg_match(self::POWER_BLOCKS, $old->getName()) === 1 || preg_match(self::POWER_BLOCKS, $new->getName()) === 1 || $this->signal->isConductor($old) !== $this->signal->isConductor($new);

        $this->notify($x, $y, $z, $far);
        $this->triggerObservers($x, $y, $z);
        $this->run();
    }

    /**
     * Makes the blocks around x y z look at their power again, for changes that are not block
     * changes (a comparator's level, a container's contents).
     */
    public function update(int $x, int $y, int $z) : void{
        $this->notify($x, $y, $z, true);
        $this->run();
    }

    /**
     * Refresh frame readers when either end of a saved circuit loads across a chunk border.
     *
     * @internal
     */
    public function refreshItemFrameComparators(Chunk $chunk) : void{
        $chunkX = $chunk->getX();
        $chunkZ = $chunk->getZ();
        $sources = [$chunk];

        foreach(Facing::HORIZONTAL as $face){
            [$dx, , $dz] = Facing::offset($face);
            $neighbor = $this->world->getChunk($chunkX + $dx, $chunkZ + $dz);

            if($neighbor !== null){
                $sources[] = $neighbor;
            }
        }

        foreach($sources as $source){
            foreach($source->getBlockEntities() as $entity){
                if(!$entity instanceof ItemFrame){
                    continue;
                }

                [$x, $y, $z] = [$entity->getX(), $entity->getY(), $entity->getZ()];
                $frame = $source->getBlock($x & 15, $y, $z & 15);

                if(!ItemFrame::isFrame($frame->getName())){
                    continue;
                }

                $face = $frame->getProperty(BlockProperties::FACING_DIRECTION);

                if(!is_int($face) || !Facing::isHorizontal($face)){
                    continue;
                }

                [$dx, , $dz] = Facing::offset($face);
                [$readerX, $readerZ] = [$x - 2 * $dx, $z - 2 * $dz];

                if($source !== $chunk && (($readerX >> 4) !== $chunkX || ($readerZ >> 4) !== $chunkZ)){
                    continue;
                }

                $reader = $this->signal->getBlock($readerX, $y, $readerZ);

                if(str_ends_with($reader->getName(), "_comparator")){
                    $this->updateComparator($readerX, $y, $readerZ, $reader);
                }
            }
        }
    }

    /**
     * @internal
     */
    public function onPistonSettled(int $x, int $y, int $z, BlockState $piston) : void{
        $this->samplePistonPower($x, $y, $z, $piston);
        $this->update($x, $y, $z);
    }

    /**
     * Updates pressure plates, tripwire and other redstone contacts.
     */
    public function tick(int $currentTick) : void{
        if($currentTick % self::DAYLIGHT_TICKS === 0){
            $this->updateDaylightDetectors();
        }

        $found = [];

        foreach($this->world->getEntities() as $entity){
            if($entity->isClosed()){
                continue;
            }

            $this->stepOnOre($entity);
            $this->tripwire->touch($entity, $currentTick);

            $projectile = $entity instanceof Projectile || $entity instanceof ThrownPotion;
            $player = $entity instanceof Player && !$entity->isDead() && $entity->getGameMode() !== GameMode::SPECTATOR;

            if(!$player && !$projectile && !$entity instanceof ItemEntity){
                continue;
            }

            $position = $entity->getPosition();
            [$x, $y, $z] = [(int) floor($position->x), (int) floor($position->y), (int) floor($position->z)];
            $name = $this->signal->getBlock($x, $y, $z)->getName();

            if(!str_ends_with($name, "_pressure_plate") ||
                (!$player && ($name === BlockIds::STONE_PRESSURE_PLATE || $name === BlockIds::POLISHED_BLACKSTONE_PRESSURE_PLATE)) ||
                ($projectile && $position->y - $y >= self::PROJECTILE_PLATE_HEIGHT)){
                continue;
            }

            $key = self::key($x, $y, $z);
            $found[$key] ??= [$x, $y, $z, 0];
            ++$found[$key][3];
        }

        $this->tripwire->release($currentTick);

        foreach($found as $key => [$x, $y, $z, $count]){
            $this->setPlate($x, $y, $z, $count);
            $this->plates[$key] ??= [$x, $y, $z, $currentTick + $this->getPlateDelay($x, $y, $z)];
        }

        foreach($this->plates as $key => [$x, $y, $z, $checkAt]){
            if($currentTick < $checkAt){
                continue;
            }

            if(isset($found[$key])){
                $this->plates[$key][3] = $currentTick + $this->getPlateDelay($x, $y, $z);
            }else{
                unset($this->plates[$key]);
                $this->setPlate($x, $y, $z, 0);
            }
        }
    }

    private function getPlateDelay(int $x, int $y, int $z) : int{
        $name = $this->signal->getBlock($x, $y, $z)->getName();
        return str_contains($name, "weighted") ? self::WEIGHTED_PLATE_DELAY : self::PLATE_DELAY;
    }

    private function notify(int $x, int $y, int $z, bool $far) : void{
        $this->enqueue($x, $y, $z);

        foreach(Facing::ALL as $face){
            [$dx, $dy, $dz] = Facing::offset($face);
            $this->enqueue($x + $dx, $y + $dy, $z + $dz);

            if($far){
                foreach(Facing::ALL as $next){
                    [$nx, $ny, $nz] = Facing::offset($next);
                    $this->enqueue($x + $dx + $nx, $y + $dy + $ny, $z + $dz + $nz);
                }
            }
        }
    }

    private function enqueue(int $x, int $y, int $z) : void{
        $this->queue[self::key($x, $y, $z)] ??= [$x, $y, $z];
    }

    private function run() : void{
        if($this->running){
            return;
        }

        $this->running = true;

        try{
            for($count = 0; $this->queue !== [] && $count < self::MAX_UPDATES; ++$count){
                $key = array_key_first($this->queue);
                [$x, $y, $z] = $this->queue[$key];
                unset($this->queue[$key]);

                $this->updateBlock($x, $y, $z);
            }

            $this->queue = [];
        }finally{
            $this->running = false;
            $this->settled = [];
        }
    }

    private function updateBlock(int $x, int $y, int $z) : void{
        $block = $this->signal->getBlock($x, $y, $z);
        $name = $block->getName();

        if(!$this->hasSupport($x, $y, $z, $block)){
            BlockSupport::popOff($this->world, $x, $y, $z, $block);
            return;
        }

        match(true){
            $name === BlockIds::REDSTONE_WIRE => $this->updateWire($x, $y, $z),
            str_ends_with($name, "_repeater") => $this->updateRepeater($x, $y, $z, $block),
            str_ends_with($name, "_comparator") => $this->updateComparator($x, $y, $z, $block),
            $name === BlockIds::REDSTONE_TORCH, $name === BlockIds::UNLIT_REDSTONE_TORCH => $this->updateTorch($x, $y, $z, $block),
            $name === BlockIds::REDSTONE_LAMP, $name === BlockIds::LIT_REDSTONE_LAMP => $this->updateLamp($x, $y, $z, $block),
            $name === BlockIds::DAYLIGHT_DETECTOR, $name === BlockIds::DAYLIGHT_DETECTOR_INVERTED => $this->updateDaylightDetector($x, $y, $z, $block),
            preg_match(self::COPPER_BULB, $name) === 1 => $this->updateCopperBulb($x, $y, $z, $block),
            $block->hasProperty(BlockProperties::DOOR_HINGE_BIT), preg_match('/(trapdoor|fence_gate)$/D', $name) === 1 => $this->updateOpenable($x, $y, $z, $block),
            $name === BlockIds::DISPENSER, $name === BlockIds::DROPPER, $name === BlockIds::CRAFTER => $this->updateTriggered($x, $y, $z, $block),
            $name === BlockIds::HOPPER => $this->updateHopper($x, $y, $z, $block),
            $name === BlockIds::TNT => $this->updateTNT($x, $y, $z),
            Rails::isRail($name) => $this->updateRail($x, $y, $z, $block),
            Pistons::isPiston($name) => $this->updatePiston($x, $y, $z, $block),
            Tripwire::isWire($name) => $this->tripwire->updateShape($x, $y, $z, $block),
            $name === BlockIds::NOTEBLOCK => NoteBlocks::updatePower($this->world, $x, $y, $z, $this->signal->getReceivedPower($x, $y, $z) > 0),
            $name === BlockIds::BELL => Bells::updatePower($this->world, $x, $y, $z, $block, $this->signal->getReceivedPower($x, $y, $z) > 0),
            default => null
        };
    }

    private function updatePiston(int $x, int $y, int $z, BlockState $piston) : void{
        if(Pistons::wantsToMove($this->world, $this->signal, $x, $y, $z, $piston)){
            //Pistons sample power every other game tick before committing to a move.
            $delay = self::PISTON_REDSTONE_TICKS - ($this->world->getCurrentTick() + 1) % self::PISTON_REDSTONE_TICKS;
            $this->schedule($x, $y, $z, $delay);
        }
    }

    private function samplePistonPower(int $x, int $y, int $z, BlockState $piston) : void{
        if(Pistons::wantsToMove($this->world, $this->signal, $x, $y, $z, $piston)){
            $powered = Pistons::isPowered($this->signal, $x, $y, $z, Pistons::getFacing($piston));
            $this->schedule($x, $y, $z, self::PISTON_REDSTONE_TICKS, $powered);
        }
    }

    private function tickPiston(int $x, int $y, int $z, BlockState $piston, ?bool $powered) : void{
        if($powered === null){
            $this->samplePistonPower($x, $y, $z, $piston);
            return;
        }

        Pistons::act($this->world, $this->signal, $x, $y, $z, $piston, $powered);

        if($powered && $this->signal->getBlock($x, $y, $z)->equals($piston)){
            $this->samplePistonPower($x, $y, $z, $piston);
        }
    }

    private function updateRail(int $x, int $y, int $z, BlockState $rail) : void{
        if(!Rails::canStay($this->world, $x, $y, $z, $rail)){
            BlockSupport::popOff($this->world, $x, $y, $z, $rail);
            return;
        }

        $name = $rail->getName();

        if($name === BlockIds::GOLDEN_RAIL || $name === BlockIds::ACTIVATOR_RAIL){
            $powered = Rails::receivesPower($this->world, $this->signal, $x, $y, $z, $rail);

            if($powered !== Rails::isPowered($rail)){
                $this->world->setBlock($x, $y, $z, $rail->withProperty(BlockProperties::RAIL_DATA_BIT, $powered));
                $this->notify($x, $y - 1, $z, false);

                if(Rails::isAscending(Rails::shapeOf($rail))){
                    $this->notify($x, $y + 1, $z, false);
                }
            }

            return;
        }

        if($name !== BlockIds::RAIL){
            return;
        }

        $key = self::key($x, $y, $z);
        $powered = $this->signal->getReceivedPower($x, $y, $z) > 0;

        if($powered === isset($this->railsPowered[$key])){
            return;
        }

        if($powered){
            $this->railsPowered[$key] = true;
        }else{
            unset($this->railsPowered[$key]);
        }

        $track = new RailTrack($this->world, $x, $y, $z, $rail);

        if($track->countPotentialConnections() === 3){
            $track->place($powered, false);
        }
    }

    /**
     * A lectern gives a short pulse when its page is turned.
     */
    public function pulseLectern(int $x, int $y, int $z) : void{
        $block = $this->signal->getBlock($x, $y, $z);

        if($block->getName() !== BlockIds::LECTERN || $block->getProperty(BlockProperties::POWERED_BIT) === true){
            return;
        }

        $this->world->setBlock($x, $y, $z, $block->withProperty(BlockProperties::POWERED_BIT, true));
        $this->schedule($x, $y, $z, self::LECTERN_PULSE);
        $this->run();
    }

    /**
     * Works out the power of every piece of wire connected to this one: each gets the power
     * put into it from outside, or one less than its strongest neighbor.
     */
    private function updateWire(int $x, int $y, int $z) : void{
        if(isset($this->settled[self::key($x, $y, $z)])){
            return;
        }

        $network = [];
        $todo = [[$x, $y, $z]];

        while(($position = array_pop($todo)) !== null && count($network) < self::MAX_WIRES){
            $key = self::key(...$position);

            if(isset($network[$key]) || $this->signal->getBlock(...$position)->getName() !== BlockIds::REDSTONE_WIRE){
                continue;
            }

            $network[$key] = $position;

            foreach($this->signal->getWireLinks(...$position) as $link){
                $todo[] = $link;
            }
        }

        $levels = [];
        $buckets = array_fill(0, 16, []);

        foreach($network as $key => $position){
            $levels[$key] = $this->signal->getWireInput(...$position);
            $buckets[$levels[$key]][] = $key;
            $this->settled[$key] = true;
        }

        for($level = 15; $level > 1; --$level){
            foreach($buckets[$level] as $key){
                if($levels[$key] !== $level){
                    continue;
                }

                foreach($this->signal->getWireLinks(...$network[$key]) as $link){
                    $linkKey = self::key(...$link);

                    if(isset($levels[$linkKey]) && $levels[$linkKey] < $level - 1){
                        $levels[$linkKey] = $level - 1;
                        $buckets[$level - 1][] = $linkKey;
                    }
                }
            }
        }

        foreach($network as $key => [$wx, $wy, $wz]){
            $state = $this->signal->getBlock($wx, $wy, $wz);
            $updated = $state->withProperty(BlockProperties::REDSTONE_SIGNAL, $levels[$key]);

            foreach($this->signal->getWireConnections($wx, $wy, $wz) as $face => $connection){
                $updated = $updated->withProperty(self::WIRE_SIDES[$face], $connection);
            }

            if(!$updated->equals($state)){
                $this->world->setBlock($wx, $wy, $wz, $updated);
            }
        }
    }

    private function updateRepeater(int $x, int $y, int $z, BlockState $block) : void{
        $locked = $this->isRepeaterLocked($x, $y, $z, $block);

        if($locked !== $block->getProperty(BlockProperties::LOCKED)){
            $block = $block->withProperty(BlockProperties::LOCKED, $locked);
            $this->world->setBlock($x, $y, $z, $block);
        }

        if($locked){
            return;
        }

        $powered = $this->signal->getPowerFrom($x, $y, $z, Facing::opposite(RedstoneSignal::getFacing($block))) > 0;

        if($powered !== ($block->getName() === BlockIds::POWERED_REPEATER)){
            $this->schedule($x, $y, $z, ((int) $block->getProperty(BlockProperties::REPEATER_DELAY) + 1) * 2);
        }
    }

    private function tickRepeater(int $x, int $y, int $z, BlockState $block) : void{
        if($this->isRepeaterLocked($x, $y, $z, $block)){
            return;
        }

        $powered = $this->signal->getPowerFrom($x, $y, $z, Facing::opposite(RedstoneSignal::getFacing($block))) > 0;

        if($powered !== ($block->getName() === BlockIds::POWERED_REPEATER)){
            $this->world->setBlock($x, $y, $z, self::rename($block, $powered ? BlockIds::POWERED_REPEATER : BlockIds::UNPOWERED_REPEATER));
        }
    }

    /**
     * A repeater stays as it is while a powered repeater or comparator points into its side.
     */
    private function isRepeaterLocked(int $x, int $y, int $z, BlockState $block) : bool{
        $facing = RedstoneSignal::getFacing($block);

        foreach([Facing::rotateLeft($facing), Facing::rotateRight($facing)] as $side){
            [$dx, , $dz] = Facing::offset($side);
            $name = $this->signal->getBlock($x + $dx, $y, $z + $dz)->getName();

            if((str_ends_with($name, "_repeater") || str_ends_with($name, "_comparator")) && $this->signal->emit($x + $dx, $y, $z + $dz, Facing::opposite($side)) > 0){
                return true;
            }
        }

        return false;
    }

    private function updateComparator(int $x, int $y, int $z, BlockState $block) : void{
        $output = $this->getComparatorResult($x, $y, $z, $block);

        if($output !== $this->signal->getComparatorOutput($x, $y, $z) || ($output > 0) !== ($block->getName() === BlockIds::POWERED_COMPARATOR)){
            $this->schedule($x, $y, $z, self::COMPARATOR_DELAY);
        }
    }

    private function tickComparator(int $x, int $y, int $z, BlockState $block) : void{
        $output = $this->getComparatorResult($x, $y, $z, $block);
        $entity = $this->world->getBlockEntity($x, $y, $z);

        if(!$entity instanceof Comparator){
            $entity = BlockEntityFactory::create($block->getName(), $x, $y, $z);

            if(!$entity instanceof Comparator){
                return;
            }

            $this->world->addBlockEntity($entity);
        }

        $changed = $entity->getOutput() !== $output;
        $entity->setOutput($output);

        $state = self::rename($block, $output > 0 ? BlockIds::POWERED_COMPARATOR : BlockIds::UNPOWERED_COMPARATOR)->withProperty(BlockProperties::OUTPUT_LIT_BIT, $output > 0);

        if(!$state->equals($block)){
            $this->world->setBlock($x, $y, $z, $state);
        }elseif($changed){
            $this->notify($x, $y, $z, true);
        }
    }

    /**
     * The comparator's output: the power or container behind it, compared with (or less) the
     * strongest side input.
     */
    private function getComparatorResult(int $x, int $y, int $z, BlockState $block) : int{
        $facing = RedstoneSignal::getFacing($block);
        [$dx, , $dz] = Facing::offset($facing);
        [$bx, $bz] = [$x - $dx, $z - $dz];
        $rear = $this->signal->getPowerFrom($x, $y, $z, Facing::opposite($facing));
        $containerSignal = $this->signal->getContainerSignal($bx, $y, $bz);

        if($containerSignal === null && $rear < 15){
            $backing = $this->signal->getBlock($bx, $y, $bz);
            [$fx, $fz] = [$bx - $dx, $bz - $dz];

            if($this->signal->isConductor($backing)){
                $containerSignal = $this->signal->getContainerSignal($fx, $y, $fz);
            }

            if($containerSignal === null && self::canReadFrameThrough($backing)){
                $frame = $this->signal->getBlock($fx, $y, $fz);

                if(ItemFrame::isFrame($frame->getName()) && $frame->getProperty(BlockProperties::FACING_DIRECTION) === Facing::opposite($facing)){
                    $entity = $this->world->getBlockEntity($fx, $y, $fz);
                    $containerSignal = $entity instanceof ItemFrame ? $entity->getSignal() : 0;
                }
            }
        }

        if($containerSignal !== null){
            $rear = $containerSignal;
        }

        $side = 0;

        foreach([Facing::rotateLeft($facing), Facing::rotateRight($facing)] as $face){
            [$sx, , $sz] = Facing::offset($face);
            $neighbor = $this->signal->getBlock($x + $sx, $y, $z + $sz);
            $name = $neighbor->getName();

            $side = max($side, match(true){
                $name === BlockIds::REDSTONE_WIRE => (int) $neighbor->getProperty(BlockProperties::REDSTONE_SIGNAL),
                $name === BlockIds::REDSTONE_BLOCK => 15,
                str_ends_with($name, "_repeater"), str_ends_with($name, "_comparator") => $this->signal->emit($x + $sx, $y, $z + $sz, Facing::opposite($face)),
                default => 0
            });
        }

        if($block->getProperty(BlockProperties::OUTPUT_SUBTRACT_BIT) === true){
            return max($rear - $side, 0);
        }

        return $rear >= $side ? $rear : 0;
    }

    /** Frame readers can see through some blocks that do not conduct redstone power. */
    private static function canReadFrameThrough(BlockState $block) : bool{
        return match($block->getName()){
            BlockIds::SLIME, BlockIds::HONEY_BLOCK => true,
            BlockIds::GLOWSTONE, BlockIds::SEA_LANTERN, BlockIds::OBSERVER => false,
            default => BlockCollision::isFullCube($block)
        };
    }

    /**
     * A torch turns off while the block it is on gets power.
     */
    private function updateTorch(int $x, int $y, int $z, BlockState $block) : void{
        if($this->isTorchBlockPowered($x, $y, $z, $block) === ($block->getName() === BlockIds::REDSTONE_TORCH)){
            $this->schedule($x, $y, $z, self::TORCH_DELAY);
        }
    }

    private function tickTorch(int $x, int $y, int $z, BlockState $block) : void{
        $key = self::key($x, $y, $z);
        $now = $this->world->getCurrentTick();
        $offs = array_values(array_filter($this->torchOffs[$key] ?? [], fn(int $tick) : bool => $now - $tick < self::TORCH_BURNOUT_TICKS));
        $lit = $block->getName() === BlockIds::REDSTONE_TORCH;
        $powered = $this->isTorchBlockPowered($x, $y, $z, $block);

        if($lit && $powered){
            $offs[] = $now;
            $this->world->setBlock($x, $y, $z, self::rename($block, BlockIds::UNLIT_REDSTONE_TORCH));
        }elseif(!$lit && !$powered){
            if(count($offs) >= self::TORCH_BURNOUT_COUNT){
                $this->schedule($x, $y, $z, self::TORCH_BURNOUT_COOLDOWN);
            }else{
                $this->world->setBlock($x, $y, $z, self::rename($block, BlockIds::REDSTONE_TORCH));
            }
        }

        if($offs === []){
            unset($this->torchOffs[$key]);
        }else{
            $this->torchOffs[$key] = $offs;
        }
    }

    private function isTorchBlockPowered(int $x, int $y, int $z, BlockState $block) : bool{
        [$dx, $dy, $dz] = Facing::offset(RedstoneSignal::getAttachment($block));
        [$ax, $ay, $az] = [$x + $dx, $y + $dy, $z + $dz];

        return $this->signal->isConductor($this->signal->getBlock($ax, $ay, $az)) && $this->signal->getPowerInto($ax, $ay, $az) > 0;
    }

    private function updateLamp(int $x, int $y, int $z, BlockState $block) : void{
        $powered = $this->signal->getReceivedPower($x, $y, $z) > 0;
        $lit = $block->getName() === BlockIds::LIT_REDSTONE_LAMP;

        if($powered && !$lit){
            $this->world->setBlock($x, $y, $z, self::rename($block, BlockIds::LIT_REDSTONE_LAMP));
        }elseif(!$powered && $lit){
            $this->schedule($x, $y, $z, self::LAMP_OFF_DELAY);
        }
    }

    /**
     * Powered TNT lights.
     */
    private function updateTNT(int $x, int $y, int $z) : void{
        if($this->signal->getReceivedPower($x, $y, $z) > 0){
            TNT::ignite($this->world, $x, $y, $z);
        }
    }

    private function tickLamp(int $x, int $y, int $z, BlockState $block) : void{
        if($block->getName() === BlockIds::LIT_REDSTONE_LAMP && $this->signal->getReceivedPower($x, $y, $z) === 0){
            $this->world->setBlock($x, $y, $z, self::rename($block, BlockIds::REDSTONE_LAMP));
        }
    }

    /**
     * Notes where the daylight sensors of a chunk that just loaded are, so they follow the sun.
     */
    public function findDaylightDetectors(Chunk $chunk) : void{
        if(self::$daylightDetectorStates === null){
            self::$daylightDetectorStates = [];
            $registry = Server::getInstance()->getBlockStateRegistry();

            foreach([BlockIds::DAYLIGHT_DETECTOR, BlockIds::DAYLIGHT_DETECTOR_INVERTED] as $name){
                for($signal = 0; $signal <= 15; ++$signal){
                    self::$daylightDetectorStates[] = BlockStateIds::get($registry->get($name, [BlockProperties::REDSTONE_SIGNAL => $signal]));
                }
            }
        }

        $key = self::chunkKey($chunk->getX(), $chunk->getZ());
        unset($this->daylightDetectors[$key]);

        foreach($chunk->findBlocks(self::$daylightDetectorStates) as [$x, $y, $z]){
            $x += $chunk->getX() << 4;
            $z += $chunk->getZ() << 4;
            $this->daylightDetectors[$key][self::key($x, $y, $z)] = [$x, $y, $z];
        }
    }

    public function forgetChunk(int $chunkX, int $chunkZ) : void{
        unset($this->daylightDetectors[self::chunkKey($chunkX, $chunkZ)]);
        $this->lightningRods->forget($chunkX, $chunkZ);
    }

    public function getLightningRods() : LightningRods{
        return $this->lightningRods;
    }

    private function updateDaylightDetectors() : void{
        foreach($this->daylightDetectors as $chunkKey => $detectors){
            foreach($detectors as $key => [$x, $y, $z]){
                if(!$this->world->isChunkTicking($x >> 4, $z >> 4)){
                    break;
                }

                $block = $this->world->getBlock($x, $y, $z);
                $name = $block->getName();

                if($name === BlockIds::DAYLIGHT_DETECTOR || $name === BlockIds::DAYLIGHT_DETECTOR_INVERTED){
                    $this->updateDaylightDetector($x, $y, $z, $block);
                }else{
                    unset($this->daylightDetectors[$chunkKey][$key]);
                }
            }
        }
    }

    /**
     * The game's own formula: the sky's light at the sensor, less what the time of day takes
     * off it, rising and falling with the sun.
     */
    private function updateDaylightDetector(int $x, int $y, int $z, BlockState $block) : void{
        $this->daylightDetectors[self::chunkKey($x >> 4, $z >> 4)][self::key($x, $y, $z)] = [$x, $y, $z];

        $level = $this->world->getSkyLight($x, $y, $z) - $this->world->getSkyDarken();

        if($block->getName() === BlockIds::DAYLIGHT_DETECTOR_INVERTED){
            $level = 15 - $level;
        }elseif($level > 0){
            $angle = $this->world->getSunAngle();
            $angle += (($angle < M_PI ? 0.0 : 2.0 * M_PI) - $angle) * 0.2;
            $level = (int) round($level * cos($angle));
        }

        $level = max(0, min(15, $level));

        if((int) $block->getProperty(BlockProperties::REDSTONE_SIGNAL) !== $level){
            $this->world->setBlock($x, $y, $z, $block->withProperty(BlockProperties::REDSTONE_SIGNAL, $level));
        }
    }

    /**
     * Copper bulbs switch on or off each time they get power.
     */
    private function updateCopperBulb(int $x, int $y, int $z, BlockState $block) : void{
        $powered = $this->signal->getReceivedPower($x, $y, $z) > 0;

        if($powered === ($block->getProperty(BlockProperties::POWERED_BIT) === true)){
            return;
        }

        $state = $block->withProperty(BlockProperties::POWERED_BIT, $powered);

        if($powered){
            $lit = $block->getProperty(BlockProperties::LIT) !== true;
            $state = $state->withProperty(BlockProperties::LIT, $lit);
            $this->playSound($lit ? LevelSoundEvent::BLOCK_COPPER_BULB_TURN_ON : LevelSoundEvent::BLOCK_COPPER_BULB_TURN_OFF, $x, $y, $z);
        }

        $this->world->setBlock($x, $y, $z, $state);
    }

    /**
     * Dispensers, droppers and crafters fire once each time they get power.
     */
    private function updateTriggered(int $x, int $y, int $z, BlockState $block) : void{
        $powered = $this->signal->getReceivedPower($x, $y, $z) > 0;
        $triggered = $block->getProperty(BlockProperties::TRIGGERED_BIT) === true;

        if($powered && !$triggered){
            $this->world->setBlock($x, $y, $z, $block->withProperty(BlockProperties::TRIGGERED_BIT, true));
            $this->schedule($x, $y, $z, self::DISPENSER_DELAY);
        }elseif(!$powered && $triggered){
            $this->world->setBlock($x, $y, $z, $block->withProperty(BlockProperties::TRIGGERED_BIT, false));
        }
    }

    private function tickTriggered(int $x, int $y, int $z) : void{
        $entity = $this->world->getBlockEntity($x, $y, $z);

        if($entity instanceof Dispenser){
            $entity->activate($this->world);
        }elseif($entity instanceof Crafter){
            $entity->craft($this->world);
        }
    }

    private function updateHopper(int $x, int $y, int $z, BlockState $block) : void{
        $powered = $this->signal->getReceivedPower($x, $y, $z) > 0;

        if($powered !== ($block->getProperty(BlockProperties::TOGGLE_BIT) === true)){
            $this->world->setBlock($x, $y, $z, $block->withProperty(BlockProperties::TOGGLE_BIT, $powered));
        }
    }

    /**
     * Doors, trapdoors and fence gates open when they get power and close when it goes. They
     * only change when the power does, so one opened by hand stays open.
     */
    private function updateOpenable(int $x, int $y, int $z, BlockState $block) : void{
        $door = $block->hasProperty(BlockProperties::DOOR_HINGE_BIT);
        $lowerY = $door && $block->getProperty(BlockProperties::UPPER_BLOCK_BIT) === true ? $y - 1 : $y;
        $powered = $this->signal->getReceivedPower($x, $lowerY, $z) > 0 || ($door && $this->signal->getReceivedPower($x, $lowerY + 1, $z) > 0);
        $key = self::key($x, $lowerY, $z);
        $was = $this->openablePowered[$key] ?? false;

        if($powered){
            $this->openablePowered[$key] = true;
        }else{
            unset($this->openablePowered[$key]);
        }

        if($was === $powered){
            return;
        }

        foreach($door ? [$lowerY, $lowerY + 1] : [$y] as $partY){
            $part = $this->signal->getBlock($x, $partY, $z);

            if($part->getName() === $block->getName() && $part->getProperty(BlockProperties::OPEN_BIT) !== $powered){
                $this->world->setBlock($x, $partY, $z, $part->withProperty(BlockProperties::OPEN_BIT, $powered));
            }
        }

        $sound = match(true){
            $door => $powered ? LevelSoundEvent::DOOR_OPEN : LevelSoundEvent::DOOR_CLOSE,
            str_ends_with($block->getName(), "trapdoor") => $powered ? LevelSoundEvent::TRAPDOOR_OPEN : LevelSoundEvent::TRAPDOOR_CLOSE,
            default => $powered ? LevelSoundEvent::FENCE_GATE_OPEN : LevelSoundEvent::FENCE_GATE_CLOSE
        };

        $this->playSound($sound, $x, $lowerY, $z);
    }

    /**
     * Observers watching x y z send a short pulse out of their back.
     */
    private function triggerObservers(int $x, int $y, int $z) : void{
        foreach(Facing::ALL as $face){
            [$dx, $dy, $dz] = Facing::offset($face);
            [$ox, $oy, $oz] = [$x + $dx, $y + $dy, $z + $dz];
            $observer = $this->signal->getBlock($ox, $oy, $oz);

            if($observer->getName() === BlockIds::OBSERVER && RedstoneSignal::getObserverFacing($observer) === Facing::opposite($face) && $observer->getProperty(BlockProperties::POWERED_BIT) !== true){
                $this->schedule($ox, $oy, $oz, self::OBSERVER_DELAY);
            }
        }
    }

    private function tickObserver(int $x, int $y, int $z, BlockState $block) : void{
        $powered = $block->getProperty(BlockProperties::POWERED_BIT) !== true;
        $this->world->setBlock($x, $y, $z, $block->withProperty(BlockProperties::POWERED_BIT, $powered));

        if($powered){
            $this->schedule($x, $y, $z, self::OBSERVER_DELAY);
        }
    }

    private function setPlate(int $x, int $y, int $z, int $count) : void{
        $block = $this->signal->getBlock($x, $y, $z);
        $name = $block->getName();

        if(!str_ends_with($name, "_pressure_plate")){
            return;
        }

        $level = match(true){
            $count === 0 => 0,
            $name === BlockIds::LIGHT_WEIGHTED_PRESSURE_PLATE => min($count, 15),
            $name === BlockIds::HEAVY_WEIGHTED_PRESSURE_PLATE => min((int) ceil($count / 10), 15),
            default => 15
        };
        $current = (int) $block->getProperty(BlockProperties::REDSTONE_SIGNAL);

        if($level === $current){
            return;
        }

        $this->world->setBlock($x, $y, $z, $block->withProperty(BlockProperties::REDSTONE_SIGNAL, $level));

        if(($level > 0) !== ($current > 0)){
            $this->playSound($level > 0 ? LevelSoundEvent::PRESSURE_PLATE_CLICK_ON : LevelSoundEvent::PRESSURE_PLATE_CLICK_OFF, $x, $y, $z);
        }
    }

    /**
     * Ticks the block at x y z after $delay game ticks, once. A tick waiting for a block that
     * was replaced by another kind is dropped.
     */
    private function schedule(int $x, int $y, int $z, int $delay, ?bool $pistonPowered = null) : void{
        $key = self::key($x, $y, $z);
        $kind = self::kind($this->signal->getBlock($x, $y, $z)->getName());

        if(($this->scheduled[$key][0] ?? null) === $kind){
            return;
        }

        $id = ++$this->nextTick;
        $this->scheduled[$key] = [$kind, $id];

        $this->world->scheduleUpdate($delay, function() use ($x, $y, $z, $key, $id, $kind, $pistonPowered) : void{
            if(($this->scheduled[$key][1] ?? null) !== $id){
                return;
            }

            unset($this->scheduled[$key]);

            $block = $this->signal->getBlock($x, $y, $z);
            $name = $block->getName();

            if(self::kind($name) !== $kind){
                return;
            }

            match(true){
                str_ends_with($name, "_repeater") => $this->tickRepeater($x, $y, $z, $block),
                str_ends_with($name, "_comparator") => $this->tickComparator($x, $y, $z, $block),
                $name === BlockIds::REDSTONE_TORCH, $name === BlockIds::UNLIT_REDSTONE_TORCH => $this->tickTorch($x, $y, $z, $block),
                $name === BlockIds::LIT_REDSTONE_LAMP => $this->tickLamp($x, $y, $z, $block),
                $name === BlockIds::OBSERVER => $this->tickObserver($x, $y, $z, $block),
                $name === BlockIds::DISPENSER, $name === BlockIds::DROPPER, $name === BlockIds::CRAFTER => $this->tickTriggered($x, $y, $z),
                $name === BlockIds::LECTERN => $this->world->setBlock($x, $y, $z, $block->withProperty(BlockProperties::POWERED_BIT, false)),
                Pistons::isPiston($name) => $this->tickPiston($x, $y, $z, $block, $pistonPowered),
                $name === BlockIds::TARGET => $this->tickTarget($x, $y, $z),
                Tripwire::isHook($name) => $this->tripwire->tickHook($x, $y, $z, $block),
                LightningRods::isRod($name) => $this->lightningRods->unpower($x, $y, $z, $block),
                default => null
            };

            $this->run();
        }, $x, $z);
    }

    /**
     * Wire, torches, levers, buttons, plates, repeaters and comparators break off when the
     * block holding them goes.
     */
    private function hasSupport(int $x, int $y, int $z, BlockState $block) : bool{
        $name = $block->getName();

        if($name === BlockIds::REDSTONE_WIRE || str_ends_with($name, "_repeater") || str_ends_with($name, "_comparator") || str_ends_with($name, "_pressure_plate")){
            return BlockCollision::isSolid($this->signal->getBlock($x, $y - 1, $z));
        }

        if($name === BlockIds::REDSTONE_TORCH || $name === BlockIds::UNLIT_REDSTONE_TORCH || $name === BlockIds::LEVER || str_ends_with($name, "_button")){
            [$dx, $dy, $dz] = Facing::offset(RedstoneSignal::getAttachment($block));

            return BlockCollision::isSolid($this->signal->getBlock($x + $dx, $y + $dy, $z + $dz));
        }

        return true;
    }

    private function playSound(string $sound, int $x, int $y, int $z) : void{
        $this->world->broadcastPacket($x, $z, LevelSoundEventPacket::create($sound, $x + 0.5, $y + 0.5, $z + 0.5));
    }

    /**
     * The same block under another name (lit and unlit lamps, powered repeaters...).
     */
    private static function rename(BlockState $block, string $name) : BlockState{
        if($block->getName() === $name){
            return $block;
        }

        $state = Server::getInstance()->getBlockStateRegistry()->getDefaultState($name);

        foreach($block->getProperties() as $property => $value){
            if($state->hasProperty($property)){
                $state = $state->withProperty($property, $value);
            }
        }

        return $state;
    }

    public function getTargetPower(int $x, int $y, int $z) : int{
        return $this->targets[self::key($x, $y, $z)] ?? 0;
    }

    public function hitTarget(int $x, int $y, int $z, Vector3 $from, Vector3 $to, bool $arrow) : void{
        $key = self::key($x, $y, $z);

        if(isset($this->targets[$key]) || $this->signal->getBlock($x, $y, $z)->getName() !== BlockIds::TARGET){
            return;
        }

        $this->targets[$key] = self::getTargetStrength($x, $y, $z, $from, $to);
        $this->notify($x, $y, $z, true);
        $this->schedule($x, $y, $z, $arrow ? self::TARGET_ARROW_TICKS : self::TARGET_TICKS);
        $this->run();
    }

    private function tickTarget(int $x, int $y, int $z) : void{
        unset($this->targets[self::key($x, $y, $z)]);
        $this->notify($x, $y, $z, true);
    }

    private function stepOnOre(Entity $entity) : void{
        if($entity instanceof Player && ($entity->isSneaking() || $entity->isDead() || $entity->getGameMode() === GameMode::SPECTATOR)){
            return;
        }

        if((!$entity instanceof Living || !$entity->isAlive()) && !$entity instanceof ItemEntity){
            return;
        }

        $position = $entity->getPosition();
        $feet = floor($position->y);

        if($position->y - $feet > 0.01){
            return;
        }

        [$x, $y, $z] = [(int) floor($position->x), (int) $feet - 1, (int) floor($position->z)];

        if(RedstoneOre::isUnlit($this->signal->getBlock($x, $y, $z)->getName())){
            RedstoneOre::light($this->world, $x, $y, $z);
        }
    }

    private static function getTargetStrength(int $x, int $y, int $z, Vector3 $from, Vector3 $to) : int{
        $start = [$from->x - $x, $from->y - $y, $from->z - $z];
        $delta = [$to->x - $from->x, $to->y - $from->y, $to->z - $from->z];
        $enter = 0.0;
        $axis = 1;

        for($i = 0; $i < 3; ++$i){
            if($delta[$i] === 0.0){
                continue;
            }

            $near = min(-$start[$i] / $delta[$i], (1 - $start[$i]) / $delta[$i]);

            if($near > $enter){
                $enter = $near;
                $axis = $i;
            }
        }

        $enter = min($enter, 1.0);
        $off = [];

        for($i = 0; $i < 3; ++$i){
            $off[$i] = ($start[$i] + $delta[$i] * $enter - 0.5) ** 2;
        }

        $distanceSquared = match($axis){
            0 => $off[1] + $off[2],
            1 => $off[0] + $off[2],
            default => $off[0] + $off[1]
        };

        return max(1, (int) ceil(15 * (1.0 - self::TARGET_DISTANCE_MULTIPLIER * sqrt($distanceSquared))));
    }

    /**
     * The block without its on or off part of the name: lit and unlit torches are one kind.
     */
    private static function kind(string $name) : string{
        return preg_replace('/^minecraft:(unpowered_|powered_|unlit_|lit_)/', 'minecraft:', $name) ?? $name;
    }

    private static function key(int $x, int $y, int $z) : string{
        return "{$x}:{$y}:{$z}";
    }

    private static function chunkKey(int $chunkX, int $chunkZ) : string{
        return "{$chunkX}:{$chunkZ}";
    }
}