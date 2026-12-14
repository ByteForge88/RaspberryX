<?php

declare(strict_types=1);

namespace raspberry\plugin\content;

use raspberry\block\BlockBreakInfo;
use raspberry\block\BlockState;
use raspberry\block\BlockStateIds;

use raspberry\entity\ActorIdentifier;
use raspberry\entity\EntityFactory;
use raspberry\entity\Mob;

use raspberry\item\Item;
use raspberry\item\ItemProperties;

use raspberry\math\Vector3;

use raspberry\nbt\NbtSerializer;
use raspberry\nbt\tag\CompoundTag;
use raspberry\nbt\tag\ListTag;
use raspberry\nbt\tag\Tag;

use raspberry\network\mcpe\resourcepack\ResourcePack;

use raspberry\plugin\PluginBase;

use raspberry\Server;

use raspberry\world\World;

use ArrayIterator;
use Closure;
use InvalidArgumentException;
use LogicException;
use Phar;
use PharData;
use RuntimeException;

use function array_column;
use function count;
use function hash;
use function hash_file;
use function in_array;
use function is_dir;
use function is_file;
use function is_finite;
use function ksort;
use function mkdir;
use function preg_match;
use function rename;
use function rtrim;
use function strcmp;
use function str_starts_with;
use function strlen;
use function substr;
use function tempnam;
use function uksort;
use function unlink;

final class CustomContent{

    private Server $server;

    private bool $closed = false;

    /** @var array<string, CompoundTag> */
    private array $blocks = [];

    /** @var list<array{string, string}> */
    private array $blockDefinitions = [];

    /** @var list<Item> */
    private array $creativeItems = [];

    public function __construct(Server $server){
        $this->server = $server;
    }

    /**
     * Packages a resource directory from the plugin PHAR for the normal pack handshake.
     */
    public function registerPack(PluginBase $plugin, string $directory = "resource_pack") : ResourcePack{
        $this->checkOpen();
        $prefix = rtrim($directory, "/") . "/";
        $files = [];

        foreach($plugin->getResources() as $name => $path){
            if(str_starts_with($name, $prefix)){
                $files[substr($name, strlen($prefix))] = $path;
            }
        }

        if(!isset($files["manifest.json"])){
            throw new InvalidArgumentException("Plugin resource pack needs resources/{$prefix}manifest.json");
        }

        ksort($files, SORT_STRING);
        $fingerprint = "";

        foreach($files as $name => $resource){
            $hash = hash_file("sha256", $resource);

            if($hash === false){
                throw new RuntimeException("Cannot read resource pack file {$name}");
            }

            $fingerprint .= $name . "\0" . $hash;
        }

        $cache = $plugin->getDataFolder() . ".resource-packs";

        if(!is_dir($cache) && !mkdir($cache, 0777, true) && !is_dir($cache)){
            throw new RuntimeException("Cannot create plugin resource pack cache");
        }

        $path = $cache . "/" . hash("sha256", $fingerprint) . ".zip";

        if(!is_file($path)){
            $temp = tempnam($cache, "pack-");

            if($temp === false){
                throw new RuntimeException("Cannot create a temporary resource pack");
            }

            $zip = $temp . ".zip";

            try{
                $archive = new PharData($zip, 0, null, Phar::ZIP);

                $archive->buildFromIterator(new ArrayIterator($files));
                unset($archive);

                if(!rename($zip, $path)){
                    throw new RuntimeException("Cannot move the resource pack into the cache");
                }
            }finally{
                @unlink($temp);

                if(is_file($zip)){
                    @unlink($zip);
                }
            }
        }

        $packs = $this->server->getResourcePacks();
        $pack = $packs->addPack($path);
        $packs->setRequired(true);
        return $pack;
    }

    /**
     * Registers an item whose icon is an item_texture.json key from a resource pack.
     */
    public function registerItem(string $id, string $name, string $icon, int $stackSize = 64) : void{
        $this->checkId($id);
        $this->addItem($id, $name, $stackSize, $icon);
    }

    /**
     * Registers a solid cube and its placeable item. The texture is a terrain_texture.json key.
     */
    public function registerBlock(string $id, string $name, string $texture, float $hardness = 1.5) : void{
        $this->checkId($id);
        $registry = $this->server->getBlockStateRegistry();

        if($registry->isRegistered($id) || $texture === "" || strlen($texture) > Item::MAX_TEXT_LENGTH || !is_finite($hardness) || $hardness < 0.0){
            throw new InvalidArgumentException("Invalid custom block definition for {$id}");
        }

        $state = new BlockState($id);
        $material = new CompoundTag()
            ->setString("texture", $texture)
            ->setString("render_method", "opaque")
            ->setFloat("ambient_occlusion", 1.0)
            ->setByte("packed_bools", 1);

        $components = new CompoundTag()
            ->setTag("minecraft:geometry", new CompoundTag()->setString("identifier", "minecraft:geometry.full_block"))
            ->setTag("minecraft:material_instances", new CompoundTag()
                ->setTag("mappings", new CompoundTag())
                ->setTag("materials", new CompoundTag()->setTag("*", $material)))
            ->setTag("minecraft:destructible_by_mining", new CompoundTag()->setFloat("value", $hardness));

        $this->addItem($id, $name, 64, null);
        $registry->registerBlock($state);
        BlockStateIds::get($state);
        BlockBreakInfo::register($id, new BlockBreakInfo($hardness, null, null, [["item" => $id, "min" => 1, "max" => 1]]));
        $this->blocks[$id] = $components;
    }

    /**
     * The factory must construct a Mob with the registered network type identifier.
     *
     * @param Closure(World, Vector3, float) : Mob $factory
     */
    public function registerEntity(string $id, Closure $factory, string $baseId = "") : void{
        $this->checkId($id);
        $actors = $this->server->getActorIdentifierRegistry();

        if($actors->get($id) !== null || EntityFactory::isRegistered($id)){
            throw new InvalidArgumentException("Entity {$id} is already registered");
        }

        $used = array_column($actors->getAll(), "runtimeId");
        $runtimeId = 10000;

        while(in_array($runtimeId, $used, true)){
            ++$runtimeId;
        }

        $actors->register(new ActorIdentifier($id, $runtimeId, $baseId, false, true));
        EntityFactory::register($id, static function(World $world, Vector3 $position, float $yaw) use($id, $factory) : Mob{
            $mob = $factory($world, $position, $yaw);

            if(!$mob instanceof Mob){
                throw new LogicException("Entity factory for {$id} must return a Mob");
            }

            if($mob->getNetworkTypeId() !== $id){
                $mob->close();
                throw new LogicException("Entity factory for {$id} returned a different network type");
            }

            return $mob;
        });
    }

    /**
     * @internal
     */
    public function closeRegistration() : void{
        if($this->closed){
            return;
        }

        $this->closed = true;
        uksort($this->blocks, static fn(string $a, string $b) : int => strcmp(hash("fnv164", $a), hash("fnv164", $b)));
        $serializer = NbtSerializer::network();

        foreach($this->blocks as $id => $components){
            $tag = new CompoundTag()
                ->setTag("components", $components)
                ->setTag("menu_category", new CompoundTag()
                    ->setString("category", "construction")
                    ->setString("group", "")
                    ->setByte("is_hidden_in_commands", 0))
                ->setInt("molangVersion", 1)
                ->setTag("permutations", new ListTag([], Tag::TAG_COMPOUND))
                ->setTag("properties", new ListTag([], Tag::TAG_COMPOUND))
                ->setTag("vanilla_block_data", new CompoundTag()->setInt("block_id", 10000 + count($this->blockDefinitions)));

            $this->blockDefinitions[] = [$id, $serializer->write($tag)];
        }
    }

    /**
     * @internal
     * @return list<array{string, string}>
     */
    public function getBlockDefinitions() : array{
        return $this->blockDefinitions;
    }

    /**
     * @internal
     * @return list<Item>
     */
    public function getCreativeItems() : array{
        return $this->creativeItems;
    }

    private function addItem(string $id, string $name, int $stackSize, ?string $icon) : void{
        $dictionary = $this->server->getItemTypeDictionary();

        if($dictionary->getRuntimeId($id) !== null || $name === "" || strlen($name) > Item::MAX_TEXT_LENGTH ||
            $stackSize < 1 || $stackSize > 64 || ($icon !== null && ($icon === "" || strlen($icon) > Item::MAX_TEXT_LENGTH))){
            throw new InvalidArgumentException("Invalid custom item definition for {$id}");
        }

        $properties = new CompoundTag()->setInt("max_stack_size", $stackSize);
        $components = new CompoundTag()
            ->setTag("item_properties", $properties)
            ->setTag("minecraft:display_name", new CompoundTag()->setString("value", $name))
            ->setTag("minecraft:max_stack_size", new CompoundTag()->setByte("value", $stackSize));

        if($icon === null){
            $components->setTag("minecraft:block_placer", new CompoundTag()
                ->setString("block", $id)
                ->setByte("canUseBlockAsIcon", 1)
                ->setTag("use_on", new ListTag([], Tag::TAG_STRING)));
        }else{
            $properties->setTag("minecraft:icon", new CompoundTag()
                ->setTag("textures", new CompoundTag()->setString("default", $icon)));
        }

        $dictionary->register($id, $components);
        ItemProperties::register($id, $name, $stackSize);
        $this->creativeItems[] = new Item($id);
    }

    private function checkId(string $id) : void{
        $this->checkOpen();

        if(strlen($id) > 128 || str_starts_with($id, "minecraft:") || preg_match('~^[a-z0-9_.-]+:[a-z0-9_./-]+$~D', $id) !== 1){
            throw new InvalidArgumentException("Custom content needs a namespaced identifier outside minecraft: {$id}");
        }
    }

    private function checkOpen() : void{
        if($this->closed){
            throw new LogicException("Custom content must be registered by a STARTUP plugin");
        }
    }
}