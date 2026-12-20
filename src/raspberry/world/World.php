<?php

declare(strict_types=1);

namespace raspberry\world;

use raspberry\Server;

use raspberry\block\BlockIds;
use raspberry\block\BlockProperties;
use raspberry\block\Block;
use raspberry\block\BlockState;
use raspberry\block\BlockSupport;
use raspberry\block\Cakes;
use raspberry\block\Coral;
use raspberry\block\FenceConnections;
use raspberry\block\WallConnections;
use raspberry\block\growth\Crops;
use raspberry\block\NetherPortals;
use raspberry\block\entity\BlockEntity;
use raspberry\block\entity\BlockEntityFactory;
use raspberry\block\entity\Campfire;
use raspberry\block\entity\ItemFrame;
use raspberry\block\entity\Jukebox;
use raspberry\block\entity\TickableBlockEntity;
use raspberry\block\entity\ContainerBlockEntity;
use raspberry\block\redstone\RedstoneUpdater;

use raspberry\world\biome\Biome;
use raspberry\world\biome\BiomeRegistry;

use raspberry\world\format\io\WorldMetadata;
use raspberry\world\format\io\WorldProvider;
use raspberry\world\generator\AsyncGenerator;
use raspberry\world\generator\Generator;
use raspberry\world\light\LightEngine;
use raspberry\world\liquid\LiquidEngine;

use raspberry\entity\Entity;
use raspberry\entity\EntityFactory;
use raspberry\entity\Mob;
use raspberry\entity\Vehicle;
use raspberry\entity\ai\MobEngine;
use raspberry\entity\object\ItemEntity;
use raspberry\entity\object\LeashKnot;

use raspberry\event\entity\EntitySpawnEvent;
use raspberry\event\entity\ItemSpawnEvent;
use raspberry\event\world\ChunkLoadEvent;
use raspberry\event\world\ChunkUnloadEvent;
use raspberry\event\world\SpawnChangeEvent;
use raspberry\event\world\WorldSaveEvent;

use raspberry\item\Item;

use raspberry\player\Player;

use raspberry\math\Vector3;

use raspberry\native\Native;

use raspberry\nbt\tag\CompoundTag;

use raspberry\network\mcpe\protocol\Packet;
use raspberry\network\mcpe\protocol\SetTimePacket;
use raspberry\network\mcpe\protocol\SyncWorldClocksPacket;
use raspberry\network\mcpe\protocol\BlockActorDataPacket;
use raspberry\network\mcpe\protocol\GameRulesChangedPacket;
use raspberry\network\mcpe\protocol\LevelEventPacket;
use raspberry\network\mcpe\protocol\SpawnParticleEffectPacket;
use raspberry\network\mcpe\protocol\PlaySoundPacket;
use raspberry\network\mcpe\protocol\UpdateBlockPacket;
use raspberry\network\mcpe\protocol\UpdateBlockSyncedPacket;
use raspberry\network\mcpe\protocol\types\block\BlockActorTransition;
use raspberry\network\mcpe\protocol\types\block\BlockChangeEntry;
use raspberry\network\mcpe\protocol\types\LevelEvent;
use raspberry\network\mcpe\protocol\types\WorldClock;
use raspberry\network\mcpe\protocol\types\WorldClockOperation;
use raspberry\network\mcpe\protocol\types\WorldClockState;

use Closure;
use JsonException;
use InvalidArgumentException;

use function basename;
use function cos;
use function count;
use function floor;
use function fmod;
use function intdiv;
use function max;
use function min;
use function mt_rand;
use function usleep;

use const M_PI;

class World{

    /** ticks in a day */
    public const int DAY_LENGTH = 24000;

    /** when the clock passes these, it is that time of day */
    public const int TIME_DAY = 1000;
    public const int TIME_NOON = 6000;
    public const int TIME_SUNSET = 12000;
    public const int TIME_NIGHT = 13000;
    public const int TIME_MIDNIGHT = 18000;
    public const int TIME_SUNRISE = 23000;

    /** the client moves its own clock on, this keeps the two from drifting apart */
    private const int TIME_SYNC_TICKS = 200;

    /** a chunk nothing has needed for this many ticks is saved and unloaded */
    public const int UNLOAD_DELAY = 600;

    private const int UNLOAD_CHECK_TICKS = 20;

    /** saving is slow, so only this many chunks go per check */
    private const int UNLOADS_PER_CHECK = 16;

    /** an update waiting in a chunk that does not tick looks again this much later */
    private const int FROZEN_DELAY = 20;

    private WorldMetadata $metadata;

    private string $folderName;

    private WorldMetadata $level;

    private Dimension $dimension;

    private ?World $overworld;

    private Generator $generator;

    private WorldProvider $provider;

    /** @var array<string, Chunk> */
    private array $chunks = [];

    /** @var array<string, list<Closure(Chunk) : void>> */
    private array $generating = [];

    /** @var array<int, Entity> keyed by runtime ID */
    private array $entities = [];

    /** @var array<string, LeashKnot> */
    private array $leashKnots = [];

    /** @var array<string, list<Mob>>|null */
    private ?array $mobsByChunk = null;

    /** @var array<int, Player> keyed by runtime ID */
    private array $players = [];

    private bool $closed = false;

    private int $currentTick = 0;

    /** @var array<int, array{int, Closure() : void, int|null, int|null}> */
    private array $scheduledUpdates = [];

    private TickingAreas $tickingAreas;

    private PortalIndex $portals;

    /** @var array<string, Chunk> */
    private array $tickingChunks = [];

    private string $tickingSignature = "";

    /** @var array<string, int> */
    private array $chunkLastUsed = [];

    private RedstoneUpdater $redstoneUpdater;

    private MobEngine $mobEngine;

    private LightEngine $light;

    private RandomTicker $randomTicker;

    private LiquidEngine $liquids;

    private Weather $weather;

    private BlockTicker $blockTicker;

    private Sleeping $sleeping;

    /** @var array<int, Entity> */
    private array $spawning = [];

    private GameRules $gameRules;

    public function __construct(WorldMetadata $metadata, Generator $generator, WorldProvider $provider, Dimension $dimension = Dimension::OVERWORLD, ?World $overworld = null, ?string $folderName = null){
        $this->metadata = $metadata;
        $this->folderName = $overworld?->getFolderName() ?? $folderName ?? basename($provider->getPath());
        $this->level = $overworld?->getMetadata() ?? $metadata;
        $this->dimension = $dimension;
        $this->overworld = $overworld;
        $this->generator = $generator;
        $this->provider = $provider;
        $this->redstoneUpdater = new RedstoneUpdater($this);
        $this->mobEngine = new MobEngine($this);
        $this->light = new LightEngine();
        $this->randomTicker = new RandomTicker($this);
        $this->liquids = new LiquidEngine($this);
        $this->weather = $overworld?->getWeather() ?? new Weather($this, $metadata);
        $this->blockTicker = new BlockTicker($this);
        $this->sleeping = new Sleeping($this);
        $this->gameRules = $overworld?->getGameRules() ?? new GameRules($metadata->gameRules);
        $this->tickingAreas = new TickingAreas($metadata);
        $this->portals = new PortalIndex($metadata);
    }

    public function getWaterCurrent(Vector3 $position, float $width, float $height) : ?Vector3{
        return $this->liquids->getWaterCurrent($position, $width, $height);
    }

    /**
     * @return array{motion: Vector3, lava: bool, buoyant: bool}|null
     */
    public function getLiquidCurrent(Vector3 $position, float $width, float $height) : ?array{
        return $this->liquids->getLiquidCurrent($position, $width, $height);
    }

    public function getTickingAreas() : TickingAreas{
        return $this->tickingAreas;
    }

    public function getPortals() : PortalIndex{
        return $this->portals;
    }

    public function preloadTickingAreas() : void{
        foreach($this->tickingAreas->getAll() as $area){
            if($area->isPreload()){
                foreach($area->getChunks() as [$chunkX, $chunkZ]){
                    $this->loadChunk($chunkX, $chunkZ);
                }
            }
        }
    }

    /**
     * Whether blocks, liquids, block entities and entities in the chunk run this tick: it is
     * within tick-distance of a player, or in a ticking area while a player is in the world.
     */
    public function isChunkTicking(int $chunkX, int $chunkZ) : bool{
        return isset($this->tickingChunks[self::chunkKey($chunkX, $chunkZ)]);
    }

    /**
     * @return array<string, Chunk>
     */
    public function getTickingChunks() : array{
        return $this->tickingChunks;
    }

    private function updateTickingChunks() : void{
        $distance = Server::getInstance()->getTickDistance();
        $signature = $distance . "/" . $this->tickingAreas->getRevision() . "/" . count($this->chunks);
        $centers = [];

        foreach($this->players as $player){
            $position = $player->getPosition();
            $centers[] = [$position->getChunkX(), $position->getChunkZ()];
            $signature .= "/" . $position->getChunkX() . ":" . $position->getChunkZ();
        }

        if($signature === $this->tickingSignature){
            return;
        }

        $this->tickingSignature = $signature;
        $ticking = [];

        foreach($centers as [$centerX, $centerZ]){
            for($dx = -$distance; $dx <= $distance; ++$dx){
                for($dz = -$distance; $dz <= $distance; ++$dz){
                    $key = self::chunkKey($centerX + $dx, $centerZ + $dz);

                    if($dx * $dx + $dz * $dz <= $distance * $distance && isset($this->chunks[$key])){
                        $ticking[$key] = $this->chunks[$key];
                    }
                }
            }
        }

        //like vanilla, ticking areas only run while someone is in the world
        if($centers !== []){
            foreach($this->tickingAreas->getAll() as $area){
                foreach($area->getChunks() as [$chunkX, $chunkZ]){
                    $key = self::chunkKey($chunkX, $chunkZ);

                    if(isset($this->chunks[$key])){
                        $ticking[$key] = $this->chunks[$key];
                    }elseif(!isset($this->generating[$key])){
                        $this->requestChunk($chunkX, $chunkZ, static function(Chunk $chunk) : void{});
                    }
                }
            }
        }

        $this->tickingChunks = $ticking;

        $coords = [];

        foreach($ticking as $chunk){
            $coords[] = [$chunk->getX(), $chunk->getZ()];
        }

        $this->liquids->setTickingChunks($coords);
        $this->mobEngine->setTickingChunks($coords);
    }

    /**
     * Saves and unloads the chunks no player can see and no ticking area holds, once they have
     * not been needed for UNLOAD_DELAY ticks.
     */
    private function unloadUnusedChunks() : void{
        $held = $this->tickingAreas->getChunkKeys();
        $wanted = [];

        foreach($this->players as $player){
            $wanted[] = $player->getNetworkSession()->getWantedChunks();
        }

        $unloaded = 0;

        foreach($this->chunks as $key => $chunk){
            $used = isset($this->tickingChunks[$key]) || isset($held[$key]) || isset($this->generating[$key]);

            foreach($wanted as $chunks){
                if($used){
                    break;
                }

                $used = isset($chunks[$key]);
            }

            if($used){
                $this->chunkLastUsed[$key] = $this->currentTick;
                continue;
            }

            if($this->currentTick - ($this->chunkLastUsed[$key] ??= $this->currentTick) < self::UNLOAD_DELAY){
                continue;
            }

            $this->unloadChunk($chunk->getX(), $chunk->getZ());

            if(++$unloaded >= self::UNLOADS_PER_CHECK){
                break;
            }
        }
    }

    public function getGameRules() : GameRules{
        return $this->gameRules;
    }

    public function getSleeping() : Sleeping{
        return $this->sleeping;
    }

    /**
     * Changes a game rule and tells the players. False when there is no such rule or the value
     * is not of its type.
     */
    public function setGameRule(string $name, bool|int $value) : bool{
        if(!$this->gameRules->set($name, $value)){
            return false;
        }

        $this->level->gameRules = $this->gameRules->toArray();
        $this->broadcastToLevel(GameRulesChangedPacket::create([$name => $value]));

        if($name === GameRules::DO_DAYLIGHT_CYCLE){
            $this->broadcastTime();
        }

        return true;
    }

    /**
     * The world clock in ticks. The time of day is this modulo DAY_LENGTH.
     */
    public function getTime() : int{
        return $this->level->time;
    }

    public function setTime(int $time) : void{
        $this->level->time = max(0, $time);
        $this->broadcastTime();
    }

    public function getWorldClockState() : WorldClockState{
        return new WorldClockState(WorldClock::idForName(WorldClock::OVERWORLD), $this->level->time, !$this->gameRules->getBool(GameRules::DO_DAYLIGHT_CYCLE));
    }

    private function broadcastTime() : void{
        $this->broadcastToLevel(SetTimePacket::create($this->level->time));
        $this->broadcastToLevel(new SyncWorldClocksPacket(WorldClockOperation::SYNC_STATE, [$this->getWorldClockState()]));
    }

    /** 0 to 23999: 0 is sunrise's end, 6000 noon, 18000 midnight */
    public function getTimeOfDay() : int{
        return $this->level->time % self::DAY_LENGTH;
    }

    /**
     * The time of day the sky shows: the clock in the overworld, always midnight in the nether
     * and noon in the end.
     */
    public function getSkyTimeOfDay() : int{
        return $this->dimension->getFixedTime() ?? $this->getTimeOfDay();
    }

    /** how many days have gone by */
    public function getDay() : int{
        return intdiv($this->level->time, self::DAY_LENGTH);
    }

    /** ticks the world has run, which /time does not change */
    public function getGameTime() : int{
        return $this->level->gameTime;
    }

    /** 0 is a full moon, 4 a new moon */
    public function getMoonPhase() : int{
        return $this->getDay() % 8;
    }

    /**
     * Where the sun is, from 0 to 1: 0 at noon, 0.5 at midnight. It moves a little faster
     * around sunrise and sunset, the way the client draws it.
     */
    public function getCelestialAngle() : float{
        $part = fmod($this->getSkyTimeOfDay() / self::DAY_LENGTH - 0.25, 1.0);

        if($part < 0){
            ++$part;
        }

        return ($part * 2.0 + (0.5 - cos($part * M_PI) / 2.0)) / 3.0;
    }

    public function getSunAngle() : float{
        return $this->getCelestialAngle() * 2.0 * M_PI;
    }

    /**
     * How much darker than full daylight the sky is, 0 at day to 11 at night. Rain and thunder
     * darken it too.
     */
    public function getSkyDarken(bool $weather = true) : int{
        $brightness = 0.5 + 2.0 * max(-0.25, min(0.25, cos($this->getSunAngle())));

        if($weather && $this->dimension->hasWeather()){
            $brightness *= 1.0 - $this->weather->getRainLevel() * 5.0 / 16.0;
            $brightness *= 1.0 - $this->weather->getThunderLevel() * 5.0 / 16.0;
        }

        return (int) ((1.0 - $brightness) * 11.0);
    }

    public function getBlockTicker() : BlockTicker{
        return $this->blockTicker;
    }

    public function getWeather() : Weather{
        return $this->weather;
    }

    /** whether rain falls on the block, see Weather::isRainingAt() */
    public function isRainingAt(int $x, int $y, int $z) : bool{
        return $this->dimension->hasWeather() && $this->weather->isRainingAt($x, $y, $z);
    }

    /** true from sunrise to sunset, when the sky is bright enough to burn the undead */
    public function isDaytime() : bool{
        return $this->getSkyDarken() < 4;
    }

    private function broadcastToPlayers(Packet $packet) : void{
        foreach($this->players as $player){
            $player->getNetworkSession()->sendDataPacket($packet);
        }
    }

    /**
     * Sends to the players in this world and its other dimensions.
     */
    public function broadcastToLevel(Packet $packet) : void{
        foreach(Server::getInstance()->getWorldManager()->getLoadedDimensions($this->getOverworld()) as $world){
            $world->broadcastToPlayers($packet);
        }
    }

    public function isClosed() : bool{
        return $this->closed;
    }

    public function getDimension() : Dimension{
        return $this->dimension;
    }

    /**
     * The overworld this world belongs to, itself for an overworld.
     */
    public function getOverworld() : World{
        return $this->overworld ?? $this;
    }

    public function getNether() : World{
        return $this->getDimensionWorld(Dimension::NETHER);
    }

    public function getEnd() : World{
        return $this->getDimensionWorld(Dimension::THE_END);
    }

    /**
     * The world of $dimension that belongs with this one, loaded or made when it is not yet.
     */
    public function getDimensionWorld(Dimension $dimension) : World{
        return Server::getInstance()->getWorldManager()->getDimensionWorld($this->getOverworld(), $dimension);
    }

    public function getMinY() : int{
        return $this->dimension->getMinY();
    }

    public function getMaxY() : int{
        return $this->dimension->getMaxY();
    }

    public function getMobEngine() : MobEngine{
        return $this->mobEngine;
    }

    public function getLightEngine() : LightEngine{
        return $this->light;
    }

    /** the light of torches, lava, glowstone and the like at a block, 0 to 15 */
    public function getBlockLight(int $x, int $y, int $z) : int{
        return $this->light->getBlockLight($x, $y, $z);
    }

    /** the light that reaches a block from the sky, 0 to 15, as it would be at noon */
    public function getSkyLight(int $x, int $y, int $z) : int{
        return $this->dimension->hasSkyLight() ? $this->light->getSkyLight($x, $y, $z) : 0;
    }

    /**
     * The light at a block the way the game counts it for growing and spawning: the brighter of
     * its block light and its sky light, the sky's dimmed by the time of day.
     */
    public function getLight(int $x, int $y, int $z) : int{
        return max($this->light->getBlockLight($x, $y, $z), $this->getSkyLight($x, $y, $z) - $this->getSkyDarken());
    }

    /** whether nothing is above the block that stops the light of the sky */
    public function canSeeSky(int $x, int $y, int $z) : bool{
        if(!$this->dimension->hasSkyLight()){
            return false;
        }

        $bottom = $this->light->getSkyBottom($x, $z);
        return $bottom !== null && $y >= $bottom;
    }

    public function getName() : string{
        return $this->getFolderName();
    }

    public function getFolderName() : string{
        return $this->folderName;
    }

    public function getSeed() : int{
        return $this->metadata->seed;
    }

    public function getMetadata() : WorldMetadata{
        return $this->metadata;
    }

    public function getGenerator() : Generator{
        return $this->generator;
    }

    public function getProvider() : WorldProvider{
        return $this->provider;
    }

    /**
     * The chunk if it is already in memory, otherwise null. Never loads or generates.
     */
    public function getChunk(int $chunkX, int $chunkZ) : ?Chunk{
        return $this->chunks[self::chunkKey($chunkX, $chunkZ)] ?? null;
    }

    public function isChunkLoaded(int $chunkX, int $chunkZ) : bool{
        return isset($this->chunks[self::chunkKey($chunkX, $chunkZ)]);
    }

    /**
     * Returns the chunk from memory, else from disk, else generates it.
     *
     * @param bool|null $generated set to true when the chunk had to be generated
     */
    public function loadChunk(int $chunkX, int $chunkZ, ?bool &$generated = null) : Chunk{
        $key = self::chunkKey($chunkX, $chunkZ);
        $generated = false;

        if(isset($this->chunks[$key])){
            return $this->chunks[$key];
        }

        if(isset($this->generating[$key])){
            $this->waitForGeneration([$key]);
            $generated = true;

            return $this->chunks[$key];
        }

        $chunk = $this->provider->loadChunk($chunkX, $chunkZ);

        if($chunk === null){
            $chunk = new Chunk($chunkX, $chunkZ, $this->dimension->getDefaultBiome());

            $this->generator->generateChunk($chunk);

            $chunk->collectGarbage();
            $chunk->setChanged();//new chunks have never been saved
            $generated = true;
        }

        if(!isset($this->chunks[$key])){
            $this->chunks[$key] = $chunk;
            $this->onChunkLoaded($chunk, $generated);
        }

        return $this->chunks[$key];
    }

    /**
     * A chunk came into memory: the mobs hear of it, the ones saved in it come back, and a
     * new chunk gets its animals.
     */
    private function onChunkLoaded(Chunk $chunk, bool $generated) : void{
        $this->chunkLastUsed[self::chunkKey($chunk->getX(), $chunk->getZ())] = $this->currentTick;
        $this->light->addChunk($chunk);
        $this->liquids->addChunk($chunk);
        $this->mobEngine->setChunk($chunk->getX(), $chunk->getZ(), $chunk);
        $this->redstoneUpdater->findDaylightDetectors($chunk);
        $this->redstoneUpdater->getLightningRods()->findIn($chunk);
        $this->redstoneUpdater->refreshItemFrameComparators($chunk);
        FenceConnections::onChunkLoaded($this, $chunk);

        foreach($chunk->getSavedEntities() as $tag){
            EntityFactory::load($this, $tag);
        }

        if($generated){
            MobSpawner::populate($this, $chunk);
        }

        (new ChunkLoadEvent($this, $chunk, $generated))->call();
    }

    /**
     * @return array<string, list<CompoundTag>>
     */
    private function saveEntities() : array{
        $saved = [];

        foreach($this->entities as $entity){
            if($entity instanceof Mob && $entity->getVehicle() !== null){
                continue;
            }

            $tag = $entity->isClosed() ? null : $entity->save();

            if($tag !== null){
                $position = $entity->getPosition();
                $saved[self::chunkKey($position->getChunkX(), $position->getChunkZ())][] = $tag;
            }
        }

        return $saved;
    }

    /**
     * Hands $onReady the chunk once it is there: right away when it is in memory or on disk,
     * later when it has to be generated and the generator does that on a worker.
     *
     * @param Closure(Chunk) : void $onReady
     */
    public function requestChunk(int $chunkX, int $chunkZ, Closure $onReady) : void{
        $key = self::chunkKey($chunkX, $chunkZ);

        if(isset($this->chunks[$key])){
            $onReady($this->chunks[$key]);
            return;
        }

        if(isset($this->generating[$key])){
            $this->generating[$key][] = $onReady;
            return;
        }

        $generator = $this->generator;

        if(!$generator instanceof AsyncGenerator){
            $onReady($this->loadChunk($chunkX, $chunkZ));
            return;
        }

        $chunk = $this->provider->loadChunk($chunkX, $chunkZ);

        if($chunk !== null){
            $this->chunks[$key] = $chunk;
            $this->onChunkLoaded($chunk, false);
            $onReady($chunk);
            return;
        }

        $this->generating[$key] = [$onReady];
        $chunk = new Chunk($chunkX, $chunkZ, $this->dimension->getDefaultBiome());

        $generator->generateChunkLater($chunk, function() use ($key, $chunk) : void{
            $waiting = $this->generating[$key] ?? [];
            unset($this->generating[$key]);

            if($this->closed){
                return;
            }

            $chunk->collectGarbage();
            $chunk->setChanged();

            if(!isset($this->chunks[$key])){
                $this->chunks[$key] = $chunk;
                $this->onChunkLoaded($chunk, true);
            }

            foreach($waiting as $onReady){
                $onReady($this->chunks[$key]);
            }
        });
    }

    /**
     * Loads every chunk within $radius chunks of the given chunk (a square). Chunks to be
     * generated are made side by side when the generator can do that.
     *
     * @return array{loaded: int, generated: int} chunks read from disk / newly generated
     */
    public function loadChunksAround(int $centerX, int $centerZ, int $radius) : array{
        if($radius < 0){
            throw new InvalidArgumentException("Radius cannot be negative");
        }

        $result = ["loaded" => 0, "generated" => 0];
        $pending = [];

        for($x = $centerX - $radius; $x <= $centerX + $radius; ++$x){
            for($z = $centerZ - $radius; $z <= $centerZ + $radius; ++$z){
                if($this->isChunkLoaded($x, $z)){
                    continue;
                }

                if(!$this->generator instanceof AsyncGenerator){
                    $this->loadChunk($x, $z, $generated);
                    ++$result[$generated ? "generated" : "loaded"];
                    continue;
                }

                $key = self::chunkKey($x, $z);
                $this->requestChunk($x, $z, static function(Chunk $chunk) : void{});

                if(isset($this->generating[$key])){
                    $pending[] = $key;
                    ++$result["generated"];
                }else{
                    ++$result["loaded"];
                }
            }
        }

        $this->waitForGeneration($pending);

        return $result;
    }

    /**
     * Blocks until the chunks are made, for when nothing can go on without them.
     *
     * @param list<string> $keys
     */
    private function waitForGeneration(array $keys) : void{
        foreach($keys as $key){
            while(isset($this->generating[$key])){
                if(Native::poll() === 0){
                    usleep(200);
                }
            }
        }
    }

    /**
     * Saves the chunk if it changed, then drops it from memory.
     */
    public function unloadChunk(int $chunkX, int $chunkZ) : void{
        $key = self::chunkKey($chunkX, $chunkZ);
        $chunk = $this->chunks[$key] ?? null;

        if($chunk === null){
            return;
        }

        (new ChunkUnloadEvent($this, $chunk))->call();

        foreach($chunk->getBlockEntities() as $blockEntity){
            if($blockEntity instanceof Jukebox){
                $blockEntity->stopSound();
            }
        }

        $saved = [];

        foreach($this->entities as $entity){
            $position = $entity->getPosition();

            if($entity instanceof Player || $entity->isClosed() || $position->getChunkX() !== $chunkX || $position->getChunkZ() !== $chunkZ ||
                ($entity instanceof Mob && $entity->getVehicle() !== null)){
                continue;
            }

            if($entity instanceof LeashKnot){
                $entity->despawnFromAll();
                continue;
            }

            $tag = $entity->save();

            if($tag !== null){
                $saved[] = $tag;
            }

            if($entity instanceof Vehicle){
                foreach($entity->getPassengers() as $passenger){
                    if($passenger instanceof Mob){
                        $passenger->releaseLeash(false);
                        $passenger->close();
                    }
                }
            }elseif($entity instanceof Mob){
                $entity->releaseLeash(false);
            }

            $entity->close();
        }

        if($saved !== [] || $chunk->getSavedEntities() !== []){
            $chunk->setSavedEntities($saved);
            $chunk->setChanged();
        }

        if($chunk->hasChanged()){
            $this->provider->saveChunk($chunk);
        }

        $this->mobEngine->setChunk($chunkX, $chunkZ, null);
        $this->redstoneUpdater->forgetChunk($chunkX, $chunkZ);
        $this->light->removeChunk($chunkX, $chunkZ);
        $this->liquids->removeChunk($chunkX, $chunkZ);
        unset($this->chunks[$key], $this->chunkLastUsed[$key], $this->tickingChunks[$key]);
    }

    /**
     * Writes every changed chunk to disk.
     *
     * @return int number of chunks written
     */
    public function save() : int{
        (new WorldSaveEvent($this))->call();
        $saved = 0;
        $entities = $this->saveEntities();

        foreach($this->chunks as $key => $chunk){
            $inChunk = $entities[$key] ?? [];

            if($inChunk !== [] || $chunk->getSavedEntities() !== []){
                $chunk->setSavedEntities($inChunk);
                $chunk->setChanged();
            }

            if($chunk->hasChanged()){
                $this->provider->saveChunk($chunk);
                $chunk->setChanged(false);
                ++$saved;
            }
        }

        $this->provider->saveMetadata($this->metadata);
        return $saved;
    }

    /**
     * Saves everything and releases the provider. The world must not be used afterward.
     *
     * @return int number of chunks written
     */
    public function close() : int{
        if($this->closed){
            return 0;
        }

        $saved = $this->save();
        $this->generating = [];
        $this->provider->close();
        $this->mobEngine->close();
        $this->light->close();
        $this->liquids->close();
        $this->chunks = [];
        $this->closed = true;
        return $saved;
    }

    /**
     * Outside the build height, use the biome at the nearest end of the column.
     *
     * @throws JsonException
     */
    public function getBiome(int $x, int $y, int $z) : Biome{
        $y = max($this->getMinY(), min($this->getMaxY(), $y));
        return BiomeRegistry::get($this->loadChunk($x >> 4, $z >> 4)->getBiome($x & 15, $y, $z & 15));
    }

    public function getBlock(int $x, int $y, int $z) : BlockState{
        if($y < $this->getMinY() || $y > $this->getMaxY()){
            return Chunk::air();
        }

        return $this->loadChunk($x >> 4, $z >> 4)->getBlock($x & 15, $y, $z & 15);
    }

    public function getBlockAt(int $x, int $y, int $z) : Block{
        return new Block(new Position($x, $y, $z, $this));
    }

    public function getSecondaryBlock(int $x, int $y, int $z) : BlockState{
        if($y < $this->getMinY() || $y > $this->getMaxY()){
            return Chunk::air();
        }

        return $this->loadChunk($x >> 4, $z >> 4)->getBlock($x & 15, $y, $z & 15, 1);
    }

    /**
     * Changes the second layer without replacing the block occupying the cell.
     */
    public function setSecondaryBlock(int $x, int $y, int $z, BlockState $block) : void{
        $chunk = $this->loadChunk($x >> 4, $z >> 4);
        $old = $chunk->getBlock($x & 15, $y, $z & 15, 1);

        if($old->equals($block)){
            return;
        }

        $primary = $chunk->getBlock($x & 15, $y, $z & 15);

        if(LiquidEngine::isWaterSource($block)){
            if(Campfire::isCampfire($primary->getName()) && $primary->getProperty(BlockProperties::EXTINGUISHED) === false){
                $campfire = $chunk->getBlockEntity($x & 15, $y, $z & 15);

                if($campfire instanceof Campfire){
                    $campfire->extinguish($this);
                }else{
                    $this->setBlock($x, $y, $z, $primary->withProperty(BlockProperties::EXTINGUISHED, true));
                }
            }elseif(($primary->hasProperty(BlockProperties::CANDLES) || Cakes::hasCandle($primary->getName())) &&
                $primary->getProperty(BlockProperties::LIT) === true){
                $this->setBlock($x, $y, $z, $primary->withProperty(BlockProperties::LIT, false));
            }
        }

        $chunk->setBlock($x & 15, $y, $z & 15, $block, 1);

        if($primary->getName() === BlockIds::SEA_PICKLE && $primary->getProperty(BlockProperties::DEAD_BIT) === LiquidEngine::isWater($block)){
            $this->setBlock($x, $y, $z, $primary->withProperty(BlockProperties::DEAD_BIT, !LiquidEngine::isWater($block)));
        }else{
            $this->light->update($x, $y, $z);
        }

        $this->liquids->onBlockChanged($x, $y, $z);

        foreach($this->getPlayersViewing($x >> 4, $z >> 4) as $player){
            $player->getNetworkSession()->sendBlockLayer($x, $y, $z, $block, 1);
        }

        if(LiquidEngine::isWater($old) && !LiquidEngine::isWater($block)){
            Coral::onWaterRemoved($this, $x, $y, $z, $primary);

            if($primary->getName() === BlockIds::SMALL_DRIPLEAF_BLOCK){
                $lowerY = $primary->getProperty(BlockProperties::UPPER_BLOCK_BIT) === true ? $y - 1 : $y;
                $lower = $chunk->getBlock($x & 15, $lowerY, $z & 15);

                if($lower->getName() === BlockIds::SMALL_DRIPLEAF_BLOCK && !BlockSupport::canStay($this, $x, $lowerY, $z, $lower)){
                    BlockSupport::popOff($this, $x, $lowerY, $z, $lower);
                }
            }
        }

        if(LiquidEngine::isWaterSource($old) && !LiquidEngine::isWaterSource($block) && $y < $this->getMaxY()){
            $above = $chunk->getBlock($x & 15, $y + 1, $z & 15);

            if($above->getName() === BlockIds::WATERLILY && !BlockSupport::canStay($this, $x, $y + 1, $z, $above)){
                BlockSupport::popOff($this, $x, $y + 1, $z, $above);
            }
        }
    }

    /**
     * @throws JsonException
     */
    public function setBlock(int $x, int $y, int $z, BlockState $block) : void{
        $this->applyBlockChange($x, $y, $z, $block);
    }

    /**
     * Changes a block and links the render update to a moving actor in this world.
     *
     * @throws JsonException
     */
    public function setBlockWithActorTransition(int $x, int $y, int $z, BlockState $block, Entity $actor,
        BlockActorTransition $transition) : void{
        if($actor->getWorld() !== $this || $actor->isClosed()){
            throw new InvalidArgumentException("The moving block actor must be active in this world");
        }

        $this->applyBlockChange($x, $y, $z, $block, $actor, $transition);
    }

    private function applyBlockChange(int $x, int $y, int $z, BlockState $block, ?Entity $actor = null,
        BlockActorTransition $transition = BlockActorTransition::BLOCK_TO_ACTOR) : void{
        $drySponge = $block->getName() === BlockIds::WET_SPONGE && $this->dimension === Dimension::NETHER;

        if($drySponge){
            $block = Server::getInstance()->getBlockStateRegistry()->getDefaultState(BlockIds::SPONGE);
        }

        $chunk = $this->loadChunk($x >> 4, $z >> 4);
        $oldState = $chunk->getBlock($x & 15, $y, $z & 15);
        $old = $oldState->getName();
        $secondary = $chunk->getBlock($x & 15, $y, $z & 15, 1);
        $newSecondary = $secondary;

        if(LiquidEngine::isWater($secondary)){
            $releaseWater = $block->getName() === BlockIds::AIR;

            if($releaseWater){
                $block = $secondary;
            }

            if($releaseWater || ($block->getName() !== $old && !LiquidEngine::canWaterlog($block))){
                $newSecondary = Server::getInstance()->getBlockStateRegistry()->getDefaultState(BlockIds::AIR);
            }
        }elseif($secondary->getName() === BlockIds::AIR && LiquidEngine::isWater($oldState) && LiquidEngine::canWaterlog($block) &&
            ($oldState->getProperty(BlockProperties::LIQUID_DEPTH) === 0 || $block->hasProperty(BlockProperties::REPEATER_DELAY) ||
                $block->hasProperty(BlockProperties::OUTPUT_SUBTRACT_BIT))){
            $newSecondary = $oldState;
        }

        if($block->getName() === BlockIds::SEA_PICKLE){
            $block = $block->withProperty(BlockProperties::DEAD_BIT, !LiquidEngine::isWater($newSecondary));
        }elseif(LiquidEngine::isWaterSource($newSecondary)){
            if(Campfire::isCampfire($block->getName())){
                $block = $block->withProperty(BlockProperties::EXTINGUISHED, true);
            }elseif($block->hasProperty(BlockProperties::CANDLES) || Cakes::hasCandle($block->getName())){
                $block = $block->withProperty(BlockProperties::LIT, false);
            }
        }

        if($old !== $block->getName() && BlockEntityFactory::getSaveId($old) !== BlockEntityFactory::getSaveId($block->getName())){
            $blockEntity = $chunk->getBlockEntity($x & 15, $y, $z & 15);

            if($blockEntity instanceof Jukebox){
                $blockEntity->stopSound();
            }

            $chunk->removeBlockEntity($x & 15, $y, $z & 15);
        }

        $tracking = $old === BlockIds::LODESTONE && $block->getName() !== $old ? Server::getInstance()->getLodestones()->remove($this, $x, $y, $z) : null;
        $secondaryChanged = !$secondary->equals($newSecondary);

        if($secondaryChanged){
            $chunk->setBlockLayers($x & 15, $y, $z & 15, $block, $newSecondary);
        }else{
            $chunk->setBlock($x & 15, $y, $z & 15, $block);
        }

        if(LeashKnot::isFence($old) && !LeashKnot::isFence($block->getName())){
            $this->getLeashKnot($x, $y, $z)?->destroy();
        }

        if($secondaryChanged || !$oldState->equals($block)){
            $this->light->update($x, $y, $z);
        }

        $blockNetworkId = null;

        foreach($this->getPlayersViewing($x >> 4, $z >> 4) as $player){
            $session = $player->getNetworkSession();

            if($actor !== null && $transition === BlockActorTransition::BLOCK_TO_ACTOR){
                $actor->spawnTo($player);
            }

            if($actor !== null && isset($actor->getViewers()[$player->getId()])){
                $blockNetworkId ??= Server::getInstance()->getBlockTranslator()->getNetworkId($block);
                $session->sendDataPacket(new UpdateBlockSyncedPacket(new BlockChangeEntry($x, $y, $z, $blockNetworkId,
                    UpdateBlockPacket::FLAG_NETWORK | UpdateBlockPacket::FLAG_NEIGHBORS, $actor->getId(), $transition->value)));
            }else{
                $session->sendBlock($x, $y, $z, $block);
            }

            if($secondaryChanged){
                $session->sendBlockLayer($x, $y, $z, $newSecondary, 1);
            }
        }

        if($tracking !== null){
            $this->broadcastToLevel($tracking);
        }

        if(!$oldState->equals($block)){
            $this->redstoneUpdater->onBlockChanged($x, $y, $z, $oldState, $block);
            $this->randomTicker->onBlockChanged($x, $y, $z, $oldState, $block);
            $this->liquids->onBlockChanged($x, $y, $z);
            $this->blockTicker->onBlockChanged($x, $y, $z, $oldState, $block);
            BlockSupport::onBlockChanged($this, $x, $y, $z, $oldState, $block);
            FenceConnections::onBlockChanged($this, $x, $y, $z, $oldState, $block);
            WallConnections::onBlockChanged($this, $x, $y, $z, $oldState, $block);
            Crops::onBlockChanged($this, $x, $y, $z, $oldState, $block);
            $this->portals->onBlockChanged($x, $y, $z, $oldState, $block);
            NetherPortals::onBlockChanged($this, $x, $y, $z, $oldState, $block);
        }elseif($secondaryChanged){
            $this->liquids->onBlockChanged($x, $y, $z);
        }

        if($drySponge){
            //Bedrock uses the cauldron steam event when a wet sponge dries.
            $this->broadcastPacket($x, $z, LevelEventPacket::create(LevelEvent::CAULDRON_EXPLODE, $x + 0.5, $y + 0.875, $z + 0.5));
        }
    }

    public function getRedstoneUpdater() : RedstoneUpdater{
        return $this->redstoneUpdater;
    }

    public function getCurrentTick() : int{
        return $this->currentTick;
    }

    public function getBlockEntity(int $x, int $y, int $z) : ?BlockEntity{
        if($y < $this->getMinY() || $y > $this->getMaxY()){
            return null;
        }

        return $this->loadChunk($x >> 4, $z >> 4)->getBlockEntity($x & 15, $y, $z & 15);
    }

    /**
     * Adds a block entity (after its block was set) and sends it to the players who see it.
     */
    public function addBlockEntity(BlockEntity $entity) : void{
        $this->loadChunk($entity->getX() >> 4, $entity->getZ() >> 4)->addBlockEntity($entity);
        $this->sendBlockEntity($entity);
    }

    /**
     * Sends a block entity's data to the players who see it, after it changed.
     */
    public function sendBlockEntity(BlockEntity $entity) : void{
        $this->getChunk($entity->getX() >> 4, $entity->getZ() >> 4)?->touch();
        $this->broadcastPacket($entity->getX(), $entity->getZ(), BlockActorDataPacket::create($entity->getX(), $entity->getY(), $entity->getZ(), $entity->getSpawnData()));

        if($entity instanceof ItemFrame){
            foreach($this->getPlayersViewing($entity->getX() >> 4, $entity->getZ() >> 4) as $player){
                Server::getInstance()->getMapManager()->watchFrame($player, $entity);
            }
        }
    }

    /**
     * The players who have been sent this chunk.
     *
     * @return list<Player>
     */
    public function getPlayersViewing(int $chunkX, int $chunkZ) : array{
        $viewers = [];

        foreach($this->players as $player){
            if($player->getNetworkSession()->hasChunk($chunkX, $chunkZ)){
                $viewers[] = $player;
            }
        }

        return $viewers;
    }

    /**
     * Shows a named particle effect (a ParticleEffect constant) to the players nearby.
     */
    public function addParticle(float $x, float $y, float $z, string $particle) : void{
        $this->broadcastPacket((int) floor($x), (int) floor($z), SpawnParticleEffectPacket::create($particle, $x, $y, $z, $this->getDimension()->value));
    }

    /**
     * Plays a Bedrock named sound to players viewing the chunk at the sound position.
     */
    public function playSound(Vector3 $position, string $sound, float $volume = 1.0, float $pitch = 1.0) : void{
        $this->broadcastPacket($position->getFloorX(), $position->getFloorZ(), PlaySoundPacket::create($sound, $position, $volume, $pitch));
    }

    /**
     * Sends a packet to the players who can see this block column, except $except.
     */
    public function broadcastPacket(int $x, int $z, Packet $packet, ?Player $except = null) : void{
        foreach($this->getPlayersViewing($x >> 4, $z >> 4) as $player){
            if($player !== $except){
                $player->getNetworkSession()->sendDataPacket($packet);
            }
        }
    }

    /**
     * @param Closure() : void $update
     */
    public function scheduleUpdate(int $delay, Closure $update, ?int $x = null, ?int $z = null) : void{
        $this->scheduledUpdates[] = [$this->currentTick + $delay, $update, $x, $z];
    }

    public function getSpawnPosition() : Vector3{
        if($this->metadata->spawn !== null){
            return $this->metadata->spawn;
        }

        $spawn = $this->generator->getSpawn();

        if($spawn !== null){
            $this->setSpawnPosition($spawn);
            return $spawn;
        }

        $chunk = $this->loadChunk(0, 0);

        for($y = $this->getMaxY(); $y >= $this->getMinY(); --$y){
            if($chunk->getBlock(0, $y, 0)->getName() !== BlockIds::AIR){
                return new Vector3(0.5, $y + 1, 0.5);
            }
        }

        return new Vector3(0.5, $this->getMinY(), 0.5);
    }

    public function getSpawnLocation() : Position{
        return Position::fromVector($this->getSpawnPosition(), $this);
    }

    public function setSpawnPosition(Vector3 $position) : void{
        $old = $this->metadata->spawn;
        $this->metadata->spawn = $position instanceof Position ? $position->asVector3() : $position;
        $this->provider->saveMetadata($this->metadata);
        (new SpawnChangeEvent($this, $old))->call();
    }

    /**
     * @internal
     */
    public function addEntity(Entity $entity) : void{
        $this->entities[$entity->getId()] = $entity;

        if($entity instanceof LeashKnot){
            [$x, $y, $z] = $entity->getFence();
            $this->leashKnots["$x:$y:$z"] = $entity;
        }

        if($entity instanceof Player){
            $this->players[$entity->getId()] = $entity;
        }else{
            $this->spawning[$entity->getId()] = $entity;
        }
    }

    /**
     * @internal
     */
    public function removeEntity(Entity $entity) : void{
        if($entity instanceof LeashKnot){
            [$x, $y, $z] = $entity->getFence();
            unset($this->leashKnots["$x:$y:$z"]);
        }

        unset($this->entities[$entity->getId()], $this->players[$entity->getId()]);
        unset($this->entities[$entity->getId()], $this->players[$entity->getId()], $this->spawning[$entity->getId()]);
    }

    public function getEntity(int $runtimeId) : ?Entity{
        return $this->entities[$runtimeId] ?? null;
    }

    public function getLeashKnot(int $x, int $y, int $z) : ?LeashKnot{
        return $this->leashKnots["$x:$y:$z"] ?? null;
    }

    /**
     * @return array<int, Entity>
     */
    public function getEntities() : array{
        return $this->entities;
    }

    /**
     * Shares one chunk index across the boats looking for riders this tick.
     *
     * @return iterable<Mob>
     * @internal
     */
    public function getMobsInNearbyChunks(Vector3 $position, float $radius) : iterable{
        if($this->mobsByChunk === null){
            $this->mobsByChunk = [];

            foreach($this->entities as $entity){
                if($entity instanceof Mob && !$entity->isClosed() && $entity->isAlive()){
                    $at = $entity->getPosition();
                    $this->mobsByChunk[self::chunkKey($at->getChunkX(), $at->getChunkZ())][] = $entity;
                }
            }
        }

        $min = $position->add(-$radius, 0, -$radius);
        $max = $position->add($radius, 0, $radius);

        for($x = $min->getChunkX(); $x <= $max->getChunkX(); ++$x){
            for($z = $min->getChunkZ(); $z <= $max->getChunkZ(); ++$z){
                yield from $this->mobsByChunk[self::chunkKey($x, $z)] ?? [];
            }
        }
    }

    /**
     * @return array<int, Player>
     */
    public function getPlayers() : array{
        return $this->players;
    }

    /**
     * Ticks block entities, runs scheduled updates and ticks every entity except players (their
     * session ticks them).
     * @throws JsonException
     */
    public function tick(int $currentTick) : void{
        $this->currentTick = $currentTick;
        $this->mobsByChunk = null;
        $this->updateTickingChunks();

        if($this->overworld === null){
            ++$this->level->gameTime;

            if($this->gameRules->getBool(GameRules::DO_DAYLIGHT_CYCLE)){
                ++$this->level->time;

                if($this->level->gameTime % self::TIME_SYNC_TICKS === 0){
                    $this->broadcastTime();
                }
            }
        }

        foreach($this->tickingChunks as $chunk){
            foreach($chunk->getBlockEntities() as $entity){
                if($entity instanceof TickableBlockEntity){
                    $entity->tick($this, $currentTick);
                }

                if($entity instanceof ContainerBlockEntity && $entity->takeContentsChanged()){
                    $this->redstoneUpdater->update($entity->getX(), $entity->getY(), $entity->getZ());
                }
            }
        }

        $this->redstoneUpdater->tick($currentTick);
        $this->randomTicker->tick();
        $this->liquids->tick($currentTick);
        $this->blockTicker->tick($currentTick);

        if($this->overworld === null){
            $this->weather->tick($this->randomTicker->getTickingChunks());
        }

        $this->sleeping->tick();
        NaturalSpawner::tick($this);

        foreach($this->scheduledUpdates as $key => [$tick, $update, $x, $z]){
            if($tick > $currentTick){
                continue;
            }

            if($x !== null && $z !== null && !$this->isChunkTicking($x >> 4, $z >> 4)){
                $this->scheduledUpdates[$key][0] = $currentTick + self::FROZEN_DELAY;
                continue;
            }

            unset($this->scheduledUpdates[$key]);
            $update();
        }

        if($this->spawning !== []){
            $spawning = $this->spawning;
            $this->spawning = [];

            foreach($spawning as $entity){
                if(!$entity->isClosed()){
                    (new EntitySpawnEvent($entity))->call();
                }
            }
        }

        foreach($this->entities as $entity){
            if($entity instanceof Player || $entity->isClosed()){
                continue;
            }

            $position = $entity->getPosition();

            if(isset($this->tickingChunks[self::chunkKey($position->getChunkX(), $position->getChunkZ())])){
                $entity->tick($currentTick);
            }
        }

        $this->mobEngine->tick();

        if($currentTick % self::UNLOAD_CHECK_TICKS === 0){
            $this->unloadUnusedChunks();
        }
    }

    /**
     * Drops an item at $position, flying off in a random direction unless $motion is given.
     */
    public function dropItem(Vector3 $position, Item $item, ?Vector3 $motion = null, int $pickupDelay = ItemEntity::DEFAULT_PICKUP_DELAY) : ?ItemEntity{
        if($item->isNull()){
            return null;
        }

        if(ItemSpawnEvent::hasHandlers()){
            $event = new ItemSpawnEvent($this, $position, $item);
            $event->call();
            $item = $event->getItem();

            if($event->isCancelled() || $item->isNull()){
                return null;
            }
        }

        $motion ??= new Vector3(mt_rand(-100, 100) / 1000, 0.2, mt_rand(-100, 100) / 1000);

        return new ItemEntity($this, $position, $item, $motion, $pickupDelay);
    }

    public function getChunkCount() : int{
        return count($this->chunks);
    }

    private static function chunkKey(int $chunkX, int $chunkZ) : string{
        return $chunkX . ":" . $chunkZ;
    }
}