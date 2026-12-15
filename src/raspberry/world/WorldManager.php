<?php

declare(strict_types=1);

namespace raspberry\world;

use raspberry\utils\Logger;

use raspberry\event\world\WorldLoadEvent;
use raspberry\event\world\WorldUnloadEvent;

use raspberry\world\format\io\RaspberryWorldProvider;
use raspberry\world\format\io\WorldImporter;
use raspberry\world\format\io\WorldMetadata;
use raspberry\world\generator\GeneratorFactory;

use Symfony\Component\Filesystem\Path;

use FilesystemIterator;
use InvalidArgumentException;
use LogicException;

use function array_values;
use function basename;
use function count;
use function is_dir;
use function preg_match;
use function strcasecmp;
use function strtolower;
use function time;

class WorldManager{

    private string $worldsPath;

    private GeneratorFactory $generatorFactory;

    private string $blockDataVersion;

    private Logger $logger;

    /** @var array<string, World> */
    private array $worlds = [];

    /** @var array<string, array<int, World>> */
    private array $dimensions = [];

    private ?World $defaultWorld = null;

    public function __construct(
        string $worldsPath,
        GeneratorFactory $generatorFactory,
        string $blockDataVersion,
        Logger $logger
    ){
        $this->worldsPath = $worldsPath;
        $this->generatorFactory = $generatorFactory;
        $this->blockDataVersion = $blockDataVersion;
        $this->logger = $logger;
    }

    public function getWorldsPath() : string{
        return $this->worldsPath;
    }

    /**
     * Whether a saved world with this name exists on disk.
     */
    public function worldExists(string $name) : bool{
        return self::isValidName($name) && RaspberryWorldProvider::exists($this->worldStoragePath($this->worldPath($name)));
    }

    /**
     * @internal
     */
    public function importWorld(string $name, string $chunker) : void{
        $this->checkNotLoaded($name);

        if($this->worldExists($name)){
            return;
        }

        $path = $this->worldPath($name);
        $format = WorldImporter::detect($path);

        if($format !== null){
            WorldImporter::convert($path, $format, $chunker, $this->logger);
        }
    }

    /**
     * Loads a saved world. Its generator comes from the world's own metadata.
     */
    public function loadWorld(string $name) : World{
        $this->checkNotLoaded($name);

        $path = $this->worldPath($name);
        $folderName = basename($path);
        $provider = new RaspberryWorldProvider($this->worldStoragePath($path), $this->logger);
        $metadata = $provider->loadMetadata();
        $generator = $this->generatorFactory->create($metadata->generator, $metadata->generatorSettings, $metadata->seed);
        $this->syncWorldName($provider, $metadata, $folderName);
        $world = $this->worlds[strtolower($folderName)] = new World($metadata, $generator, $provider, folderName: $folderName);
        $world->preloadTickingAreas();

        (new WorldLoadEvent($world))->call();
        return $world;
    }

    /**
     * Creates a new, empty world on disk. Chunks generate as they are loaded.
     */
    public function createWorld(string $name, string $generatorName, string $generatorSettings = "", int $seed = 0) : World{
        $this->checkNotLoaded($name);

        if($this->worldExists($name)){
            throw new LogicException("World '{$name}' already exists on disk");
        }

        $path = $this->worldPath($name);

        if(($format = WorldImporter::detect($path)) !== null){
            throw new LogicException("World '{$name}' uses {$format}. Set it as the default world to import it at startup.");
        }

        //create the generator first, so invalid settings fail before anything is written
        $generator = $this->generatorFactory->create($generatorName, $generatorSettings, $seed);

        $folderName = basename($path);
        $metadata = new WorldMetadata($folderName, $generatorName, $generatorSettings, time(), $this->blockDataVersion);
        $metadata->seed = $seed;

        $provider = new RaspberryWorldProvider($path, $this->logger);
        $provider->saveMetadata($metadata);

        $world = $this->worlds[strtolower($folderName)] = new World($metadata, $generator, $provider, folderName: $folderName);

        (new WorldLoadEvent($world))->call();

        return $world;
    }

    public function getWorld(string $name) : ?World{
        return $this->worlds[strtolower($name)] ?? null;
    }

    /**
     * Finds a loaded world by its folder name.
     */
    public function getWorldByName(string $name) : ?World{
        return $this->getWorld($name);
    }

    public function getDimensionWorld(World $overworld, Dimension $dimension) : World{
        $overworld = $overworld->getOverworld();

        if($dimension === Dimension::OVERWORLD){
            return $overworld;
        }

        $folderName = $overworld->getFolderName();
        $key = strtolower($folderName);

        if(isset($this->dimensions[$key][$dimension->value])){
            return $this->dimensions[$key][$dimension->value];
        }

        if(($this->worlds[$key] ?? null) !== $overworld){
            throw new InvalidArgumentException("World '{$overworld->getName()}' is not managed by this WorldManager");
        }

        $provider = new RaspberryWorldProvider(Path::join($overworld->getProvider()->getPath(), $dimension->getFolder()), $this->logger);
        $seed = $overworld->getMetadata()->seed;

        if(RaspberryWorldProvider::exists($provider->getPath())){
            $metadata = $provider->loadMetadata();
            $this->syncWorldName($provider, $metadata, $folderName);
        }else{
            $metadata = new WorldMetadata($folderName, GeneratorFactory::forDimension($dimension), "", time(), $this->blockDataVersion);
            $metadata->seed = $seed;
            $provider->saveMetadata($metadata);
        }

        $generator = $this->generatorFactory->create($metadata->generator, $metadata->generatorSettings, $seed);
        $world = $this->dimensions[$key][$dimension->value] = new World($metadata, $generator, $provider, $dimension, $overworld);
        $world->preloadTickingAreas();

        (new WorldLoadEvent($world))->call();
        return $world;
    }

    /**
     * @return list<World>
     */
    public function getLoadedDimensions(World $world) : array{
        $overworld = $world->getOverworld();
        return [$overworld, ...array_values($this->dimensions[strtolower($overworld->getFolderName())] ?? [])];
    }

    public function isWorldLoaded(string $name) : bool{
        return isset($this->worlds[strtolower($name)]);
    }

    /**
     * @return list<World>
     */
    public function getWorlds() : array{
        $worlds = array_values($this->worlds);

        foreach($this->dimensions as $dimensions){
            foreach($dimensions as $world){
                $worlds[] = $world;
            }
        }

        return $worlds;
    }

    public function getWorldCount() : int{
        return count($this->worlds);
    }

    public function hasDefaultWorld() : bool{
        return $this->defaultWorld !== null;
    }

    public function getDefaultWorld() : World{
        return $this->defaultWorld ?? throw new LogicException("No default world has been set");
    }

    public function setDefaultWorld(World $world) : void{
        if(($this->worlds[strtolower($world->getFolderName())] ?? null) !== $world){
            throw new InvalidArgumentException("World '{$world->getName()}' is not managed by this WorldManager");
        }

        $this->defaultWorld = $world;
    }

    /**
     * Saves changed chunks of every loaded world.
     *
     * @return int number of chunks written
     */
    public function saveAll() : int{
        $saved = 0;

        foreach($this->getWorlds() as $world){
            $saved += $world->save();
        }

        return $saved;
    }

    /**
     * Saves and unloads a world. The default world can only be unloaded by close().
     *
     * @return int number of chunks written
     */
    public function unloadWorld(World $world) : int{
        $key = strtolower($world->getFolderName());

        if($world->getDimension() !== Dimension::OVERWORLD){
            if(($this->dimensions[$key][$world->getDimension()->value] ?? null) !== $world){
                throw new InvalidArgumentException("World '{$world->getName()}' is not managed by this WorldManager");
            }

            (new WorldUnloadEvent($world))->call();

            unset($this->dimensions[$key][$world->getDimension()->value]);

            return $world->close();
        }

        if($world === $this->defaultWorld){
            throw new LogicException("The default world cannot be unloaded");
        }

        if(($this->worlds[$key] ?? null) !== $world){
            throw new InvalidArgumentException("World '{$world->getName()}' is not managed by this WorldManager");
        }

        $saved = 0;

        foreach($this->dimensions[$key] ?? [] as $dimension){
            $saved += $this->unloadWorld($dimension);
        }

        unset($this->dimensions[$key]);

        (new WorldUnloadEvent($world))->call();

        unset($this->worlds[$key]);

        return $saved + $world->close();
    }

    /**
     * Saves and unloads every world, including the default one (server shutdown).
     *
     * @return int number of chunks written
     */
    public function close() : int{
        $saved = 0;

        foreach($this->getWorlds() as $world){
            (new WorldUnloadEvent($world))->call();
            $saved += $world->close();
        }

        $this->worlds = [];
        $this->dimensions = [];
        $this->defaultWorld = null;
        return $saved;
    }

    /**
     * World names are folder names, so only allow characters that are safe on Windows and Linux.
     */
    public static function isValidName(string $name) : bool{
        return preg_match("/^[A-Za-z0-9][A-Za-z0-9 _-]{0,63}$/D", $name) === 1;
    }

    private function checkNotLoaded(string $name) : void{
        if(!self::isValidName($name)){
            throw new InvalidArgumentException("Invalid world name '{$name}': use 1-64 letters, digits, spaces, '_' or '-', starting with a letter or digit");
        }

        if($this->isWorldLoaded($name)){
            throw new LogicException("World '{$name}' is already loaded");
        }
    }

    private function worldPath(string $name) : string{
        $path = Path::join($this->worldsPath, $name);

        if(PHP_OS_FAMILY === "Windows" && is_dir($path)){
            foreach(new FilesystemIterator($this->worldsPath) as $entry){
                $folderName = $entry->getFilename();

                if($folderName === $name){
                    return Path::join($this->worldsPath, $name);
                }

                if(strcasecmp($folderName, $name) === 0 && $entry->isDir()){
                    $path = Path::join($this->worldsPath, $folderName);
                }
            }
        }

        return $path;
    }

    private function worldStoragePath(string $path) : string{
        $converted = WorldImporter::convertedPath($path);

        return !RaspberryWorldProvider::exists($path) && RaspberryWorldProvider::exists($converted) ? $converted : $path;
    }

    private function syncWorldName(RaspberryWorldProvider $provider, WorldMetadata $metadata, string $folderName) : void{
        if($metadata->name !== $folderName){
            $metadata->name = $folderName;
            $provider->saveMetadata($metadata);
        }
    }
}