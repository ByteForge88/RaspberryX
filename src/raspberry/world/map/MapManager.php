<?php

declare(strict_types=1);

namespace raspberry\world\map;

use raspberry\block\BlockStateRegistry;
use raspberry\block\entity\ItemFrame;

use raspberry\item\Item;
use raspberry\item\ItemIds;

use raspberry\math\Vector3;

use raspberry\native\Native;

use raspberry\nbt\NbtSerializer;
use raspberry\nbt\tag\ByteArrayTag;
use raspberry\nbt\tag\CompoundTag;

use raspberry\player\GameMode;
use raspberry\player\Player;

use raspberry\utils\Config;

use raspberry\world\Dimension;
use raspberry\world\World;

use InvalidArgumentException;
use OverflowException;
use RuntimeException;
use UnexpectedValueException;
use WeakMap;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

use function count;
use function file_get_contents;
use function floor;
use function is_file;
use function max;
use function min;
use function preg_match;
use function spl_object_id;
use function strlen;

class MapManager{

    public const int UPDATE_TICKS = 10;

    private const int MAX_WORKERS = 4;

    private const int MAX_REQUESTS_PER_TICK = 8;

    /** @var array<int, MapData> */
    private array $maps = [];

    /** @var array<int, int> */
    private array $savedRevisions = [];

    /** @var array<int, true> */
    private array $rendering = [];

    /** @var WeakMap<Player, array<int, array{int, array}>> */
    private WeakMap $sent;

    /** @var WeakMap<Player, array{int, int}> */
    private WeakMap $requests;

    /** @var WeakMap<Player, array<int, array{World, ItemFrame}>> */
    private WeakMap $frames;

    private Config $index;

    private Filesystem $filesystem;

    private int $renderOffset = 0;

    private string $path;

    private BlockStateRegistry $blocks;

    public function __construct(string $path, BlockStateRegistry $blocks){
        $this->path = $path;
        $this->blocks = $blocks;

        $this->filesystem = new Filesystem();
        $this->index = new Config(Path::join($path, "index.json"), Config::JSON, ["nextId" => 1]);
        $this->sent = new WeakMap();
        $this->requests = new WeakMap();
        $this->frames = new WeakMap();
    }

    /**
     * Creates a persistent map aligned to the vanilla grid. A locked map can have a plugin-supplied texture.
     */
    public function createMap(World $world, int $x, int $z, int $scale = 0, bool $locked = false, ?string $pixels = null) : MapData{
        if($scale < 0 || $scale > MapData::MAX_SCALE){
            throw new InvalidArgumentException("Map scale must be between 0 and " . MapData::MAX_SCALE);
        }

        $span = MapData::SIZE << $scale;
        $map = new MapData($this->reserveMapId(), $world->getOverworld()->getName(), $world->getDimension(),
            self::alignCenter($x, $span), self::alignCenter($z, $span), $scale, $locked, $pixels);
        $this->storeNewMap($map);
        return $map;
    }

    /**
     * @internal
     */
    public function prepareCartographyMap(MapData $source, bool $locked) : MapData{
        if($source->locked || (!$locked && $source->scale >= MapData::MAX_SCALE)){
            throw new UnexpectedValueException("This map cannot be " . ($locked ? "locked" : "zoomed out"));
        }

        $scale = $source->scale + (int) !$locked;
        $span = MapData::SIZE << $scale;

        return new MapData($this->reserveMapId(), $source->worldName, $source->dimension,
            $locked ? $source->centerX : self::alignCenter($source->centerX, $span),
            $locked ? $source->centerZ : self::alignCenter($source->centerZ, $span),
            $scale, $locked, $locked ? $source->getPixels() : null);
    }

    /**
     * @internal
     */
    public function storeNewMap(MapData $map) : void{
        $this->index->save();
        $this->saveMap($map);
        $this->maps[$map->id] = $map;
    }

    private function reserveMapId() : int{
        $id = max(1, $this->index->getInt("nextId"));

        while($id < 0x7fffffff && (isset($this->maps[$id]) || is_file($this->mapPath($id)))){
            ++$id;
        }

        if($id >= 0x7fffffff){
            throw new OverflowException("No map IDs left");
        }

        $this->index->set("nextId", $id + 1);
        return $id;
    }

    private static function alignCenter(int $coordinate, int $span) : int{
        return (int) floor(($coordinate + 64) / $span) * $span + ($span >> 1) - 64;
    }

    public function getMap(int $id) : ?MapData{
        if(isset($this->maps[$id])){
            return $this->maps[$id];
        }

        if($id < 1 || $id >= 0x7fffffff || !is_file($path = $this->mapPath($id))){
            return null;
        }

        $bytes = file_get_contents($path);
        if($bytes === false){
            throw new RuntimeException("Cannot read map {$id}");
        }

        $tag = NbtSerializer::littleEndian()->read($bytes);
        $world = $tag->getString("World");
        $dimension = Dimension::tryFrom($tag->getByte("Dimension", -1));
        $scale = $tag->getByte("Scale");
        $x = $tag->getInt("X");
        $z = $tag->getInt("Z");
        $pixels = $tag->getTag("Pixels");

        if($world === null || $dimension === null || $scale === null || $x === null || $z === null || !$pixels instanceof ByteArrayTag){
            throw new RuntimeException("Invalid saved map {$id}");
        }

        $map = new MapData($id, $world, $dimension, $x, $z, $scale, $tag->getByte("Locked", 0) !== 0, $pixels->getValue());
        $this->savedRevisions[$id] = $map->getRevision();
        return $this->maps[$id] = $map;
    }

    /**
     * @internal
     */
    public function activate(Player $player, Item $blank) : void{
        $inventory = $player->getInventory();

        if($blank->getId() !== ItemIds::EMPTY_MAP || !$inventory->getItemInHand()->equals($blank)){
            return;
        }

        $position = $player->getPosition();
        $map = $this->createMap($player->getWorld(), $position->getFloorX(), $position->getFloorZ());
        $locator = $blank->getMeta() === 2;
        $filled = $map->getItem($locator)->setCustomName($blank->getCustomName())->setLore($blank->getLore());

        if($blank->getCount() === 1 && !$player->getGameMode()->hasInstantBuild()){
            $inventory->setItemInHand($filled);
        }else{
            if(!$player->getGameMode()->hasInstantBuild()){
                $inventory->setItemInHand((clone $blank)->setCount($blank->getCount() - 1));
            }

            foreach($inventory->addItem($filled) as $leftover){
                $player->dropItem($leftover);
            }
        }

        $this->sendMap($player, $map, $locator);
    }

    /**
     * Sends a map's current texture, including the locator markers when requested.
     */
    public function sendMap(Player $player, MapData $map, bool $locator = false) : void{
        $player->getNetworkSession()->sendDataPacket($map->createPacket(true, $this->getDecorations($player, $map, $locator)));
    }

    /**
     * @internal
     */
    public function requestMap(Player $player, int $id, int $tick) : void{
        [$lastTick, $count] = $this->requests[$player] ?? [-1, 0];
        $count = $tick === $lastTick ? $count : 0;

        if($count >= self::MAX_REQUESTS_PER_TICK){
            return;
        }

        $this->requests[$player] = [$tick, $count + 1];

        $items = [...$player->getInventory()->getContents(), ...$player->getOffHandInventory()->getContents(),
            ...$player->getUIInventory()->getContents(), ...$this->getFramedMaps($player)];

        foreach($items as $item){
            if(MapData::getIdFromItem($item) === $id){
                $map = $this->getMap($id);

                if($map !== null){
                    $this->sendMap($player, $map, self::isLocator($item));
                }

                return;
            }
        }
    }

    /**
     * @internal
     */
    public function watchFrame(Player $player, ItemFrame $frame) : void{
        $item = $frame->getItem();
        if($item === null || MapData::getIdFromItem($item) === null){
            return;
        }

        $frames = $this->frames[$player] ?? [];
        $frames[spl_object_id($frame)] = [$player->getWorld(), $frame];
        $this->frames[$player] = $frames;
    }

    /**
     * @internal
     *
     * @param list<Player> $players
     */
    public function tick(array $players, int $tick) : void{
        if($tick % self::UPDATE_TICKS !== 0){
            return;
        }

        $candidates = [];

        foreach($players as $player){
            if(!$player->isSpawned() || $player->isDead() || $player->getGameMode() === GameMode::SPECTATOR){
                unset($this->sent[$player]);
                continue;
            }

            $held = [$player->getInventory()->getItemInHand(), ...$player->getOffHandInventory()->getContents()];
            $visible = [];

            foreach($held as $item){
                $id = MapData::getIdFromItem($item);
                if($id !== null){
                    $visible[$id] = ($visible[$id] ?? false) || self::isLocator($item);
                }
            }

            $heldIds = $visible;

            foreach($this->getFramedMaps($player) as $item){
                $id = MapData::getIdFromItem($item);
                $visible[$id] = ($visible[$id] ?? false) || self::isLocator($item);
            }

            $sent = [];

            foreach($visible as $id => $locator){
                $map = $this->getMap($id);
                if($map === null){
                    continue;
                }

                $decorations = $this->getDecorations($player, $map, $locator);
                $revision = $map->getRevision();
                [$lastRevision, $oldDecorations] = ($this->sent[$player] ?? [])[$id] ?? [-1, null];

                if($lastRevision !== $revision || $oldDecorations !== $decorations){
                    $player->getNetworkSession()->sendDataPacket($map->createPacket($lastRevision !== $revision, $decorations));
                }

                $sent[$id] = [$revision, $decorations];
                $world = $player->getWorld();

                if(isset($heldIds[$id]) && !$map->locked && !isset($this->rendering[$id]) && $world->getDimension() === $map->dimension &&
                    $world->getOverworld()->getName() === $map->worldName){
                    $candidates[] = [$map, $player];
                }
            }

            $this->sent[$player] = $sent;
        }

        $count = count($candidates);
        $start = $count === 0 ? 0 : $this->renderOffset++ % $count;
        for($i = 0; $i < $count && count($this->rendering) < self::MAX_WORKERS; ++$i){
            [$map, $player] = $candidates[($start + $i) % $count];

            if(!isset($this->rendering[$map->id])){
                $this->render($map, $player->getWorld(), $player->getPosition());
            }
        }
    }

    public function save() : void{
        foreach($this->maps as $id => $map){
            if($this->savedRevisions[$id] !== $map->getRevision()){
                $this->saveMap($map);
            }
        }
    }

    /** @return list<Item> */
    private function getFramedMaps(Player $player) : array{
        $frames = $this->frames[$player] ?? [];
        $world = $player->getWorld();
        $items = [];

        foreach($frames as $key => [$frameWorld, $frame]){
            [$x, $y, $z] = [$frame->getX(), $frame->getY(), $frame->getZ()];
            $item = $frame->getItem();

            if($frameWorld !== $world || $item === null || MapData::getIdFromItem($item) === null ||
                !$player->getNetworkSession()->hasChunk($x >> 4, $z >> 4) ||
                $world->getChunk($x >> 4, $z >> 4)?->getBlockEntity($x & 15, $y, $z & 15) !== $frame){
                unset($frames[$key]);
                continue;
            }

            $items[] = $item;
        }

        $this->frames[$player] = $frames;
        return $items;
    }

    private function render(MapData $map, World $world, Vector3 $position) : void{
        $size = MapData::SIZE << $map->scale;
        $left = $map->centerX - ($size >> 1);
        $top = $map->centerZ - ($size >> 1);
        $x = $position->getFloorX();
        $z = $position->getFloorZ();
        $radius = $map->dimension === Dimension::NETHER ? 64 : 128;
        $chunks = [];

        for($cx = max($left, $x - $radius) >> 4, $endX = min($left + $size - 1, $x + $radius) >> 4; $cx <= $endX; ++$cx){
            for($cz = max($top - (1 << $map->scale), $z - $radius - 16) >> 4, $endZ = min($top + $size - 1, $z + $radius) >> 4; $cz <= $endZ; ++$cz){
                $chunk = $world->getChunk($cx, $cz);

                if($chunk !== null){
                    $chunks[] = [$chunk->getHandle(), $cx, $cz];
                }
            }
        }

        if($chunks === []){
            return;
        }

        MapColors::teach($this->blocks);
        $ffi = Native::get();
        $count = count($chunks);
        $handles = $ffi->new("uint64_t[{$count}]");
        $coords = $ffi->new("int32_t[" . ($count * 2) . "]");

        foreach($chunks as $index => [$handle, $cx, $cz]){
            $handles[$index] = $handle;
            $coords[$index * 2] = $cx;
            $coords[$index * 2 + 1] = $cz;
        }

        $id = $ffi->rx_map_render($handles, $coords, $count, $left, $top, $x, $z, $map->scale, $map->dimension->value,
            $map->getPixels(), MapData::PIXELS_LENGTH);

        if($id !== 0){
            $this->rendering[$map->id] = true;
            $revision = $map->getRevision();

            Native::await($id, function(string $pixels) use($map, $revision) : void{
                unset($this->rendering[$map->id]);

                if(strlen($pixels) === MapData::PIXELS_LENGTH && $revision === $map->getRevision()){
                    $map->setPixels($pixels);
                }
            });
        }
    }

    /** @return array<int, array{int, int, int, int, string, int}> */
    private function getDecorations(Player $viewer, MapData $map, bool $locator) : array{
        $world = $viewer->getWorld();

        if(!$locator || $world->getDimension() !== $map->dimension || $world->getOverworld()->getName() !== $map->worldName){
            return [];
        }

        $step = 1 << $map->scale;
        $decorations = [];

        foreach($world->getPlayers() as $player){
            if(!$player->isSpawned() || $player->isDead() || $player->getGameMode() === GameMode::SPECTATOR){
                continue;
            }

            $helmet = $player->getArmorInventory()->getHelmet()->getId();

            if(preg_match('/^minecraft:(carved_pumpkin|\w+_head|\w+_skull)$/D', $helmet) === 1){
                continue;
            }

            $position = $player->getPosition();
            $x = (int) floor(($position->x - $map->centerX) * 2 / $step);
            $z = (int) floor(($position->z - $map->centerZ) * 2 / $step);

            if($x < -128 || $x > 127 || $z < -128 || $z > 127){
                continue;
            }

            $rotation = (int) floor($player->getYaw() / 22.5 + 0.5) & 15;
            $color = $player === $viewer ? 0xffffffff : 0xedededff;
            $decorations[$player->getId()] = [0, $rotation, $x, $z, "", $color];
        }

        return $decorations;
    }

    private static function isLocator(Item $item) : bool{
        return $item->getExtraTags()->getByte("map_display_players", 0) !== 0;
    }

    private function saveMap(MapData $map) : void{
        $tag = (new CompoundTag())
            ->setString("World", $map->worldName)
            ->setByte("Dimension", $map->dimension->value)
            ->setByte("Scale", $map->scale)
            ->setByte("Locked", (int) $map->locked)
            ->setInt("X", $map->centerX)
            ->setInt("Z", $map->centerZ)
            ->setTag("Pixels", new ByteArrayTag($map->getPixels()));

        $this->filesystem->dumpFile($this->mapPath($map->id), NbtSerializer::littleEndian()->write($tag));
        $this->savedRevisions[$map->id] = $map->getRevision();
    }

    private function mapPath(int $id) : string{
        return Path::join($this->path, "{$id}.nbt");
    }
}