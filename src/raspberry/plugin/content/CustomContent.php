<?php

declare(strict_types=1);

namespace raspberry\plugin\content;

use raspberry\block\BlockBreakInfo;
use raspberry\block\BlockState;
use raspberry\block\BlockStateIds;

use raspberry\entity\ActorIdentifier;
use raspberry\entity\EntityFactory;
use raspberry\entity\Mob;

use raspberry\event\player\PlayerInteractEntityEvent;
use raspberry\event\player\PlayerInteractEvent;
use raspberry\event\player\PlayerItemUseEvent;

use raspberry\item\Item;
use raspberry\item\ItemNames;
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
use function is_string;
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

    private const array BLOCK_FACES = ["up", "down", "north", "south", "east", "west"];

    private Server $server;

    private bool $closed = false;

    /** @var array<string, array{CompoundTag, ?float}> */
    private array $blocks = [];

    /** @var list<array{string, string}> */
    private array $blockDefinitions = [];

    /** @var list<Item> */
    private array $creativeItems = [];

    /** @var array<string, Closure(PlayerItemUseEvent) : void> */
    private array $itemUseHandlers = [];

    /** @var array<string, Closure(PlayerInteractEvent) : bool> */
    private array $itemUseOnHandlers = [];

    /** @var array<string, int> */
    private array $itemCooldowns = [];

    /** @var array<string, Closure(PlayerInteractEvent) : bool> */
    private array $blockInteractHandlers = [];

    /** @var array<string, int> */
    private array $blockLightLevels = [];

    /** @var array<string, array{Closure(PlayerInteractEntityEvent) : bool, string}> */
    private array $entityInteractions = [];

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
     *
     * @param (Closure(PlayerItemUseEvent) : void)|null $onUse
     * @param (Closure(PlayerInteractEvent) : bool)|null $onUseOn
     */
    public function registerItem(string $id, string $name, string $icon, int $stackSize = 64, int $durability = 0, ?int $attackDamage = null, bool $handheld = false,
        ?Closure $onUse = null, ?Closure $onUseOn = null, int $cooldownTicks = 0) : void{
        $this->checkId($id);

        if($cooldownTicks < 0 || $cooldownTicks > 0x7fffffff || ($cooldownTicks > 0 && $onUse === null && $onUseOn === null)){
            throw new InvalidArgumentException("Invalid custom item cooldown for {$id}");
        }

        $this->addItem($id, $name, $stackSize, $icon, $durability, $attackDamage, $handheld, cooldownTicks: $cooldownTicks);

        if($cooldownTicks > 0){
            $this->itemCooldowns[$id] = $cooldownTicks;
        }

        if($onUse !== null){
            $this->itemUseHandlers[$id] = $onUse;
        }

        if($onUseOn !== null){
            $this->itemUseOnHandlers[$id] = $onUseOn;
        }
    }

    /**
     * Registers a solid cube and its placeable item. Textures are terrain_texture.json keys.
     *
     * @param string|array<string, string> $texture one texture or a map of faces and the "*" fallback
     * @param (Closure(PlayerInteractEvent) : bool)|null $onInteract
     * @param list<Item>|null $drops custom drops, or null to drop the block itself
     */
    public function registerBlock(string $id, string $name, string|array $texture, float $hardness = 1.5, ?float $blastResistance = null, int $lightLevel = 0, ?Closure $onInteract = null,
        ?array $drops = null, int $xp = 0) : void{
        $this->checkId($id);
        $registry = $this->server->getBlockStateRegistry();

        if($registry->isRegistered($id) || !is_finite($hardness) || $hardness < 0.0 || $lightLevel < 0 || $lightLevel > 15 || $xp < 0 ||
            ($blastResistance !== null && (!is_finite($blastResistance) || $blastResistance < 0.0 || $blastResistance > 3.402823466e38))){
            throw new InvalidArgumentException("Invalid custom block definition for {$id}");
        }

        $state = new BlockState($id);
        $materials = $this->createBlockMaterials(is_string($texture) ? ["*" => $texture] : $texture);
        $defaultDrops = $drops === null ? [["item" => $id, "min" => 1, "max" => 1]] : [];
        $drops = $drops === null ? null : $this->copyDrops($drops, $id);

        $components = new CompoundTag()
            ->setTag("minecraft:geometry", new CompoundTag()->setString("identifier", "minecraft:geometry.full_block"))
            ->setTag("minecraft:material_instances", new CompoundTag()
                ->setTag("mappings", new CompoundTag())
                ->setTag("materials", $materials))
            ->setTag("minecraft:destructible_by_mining", new CompoundTag()->setFloat("value", $hardness));

        if($lightLevel > 0){
            $components->setTag("minecraft:light_emission", new CompoundTag()->setByte("emission", $lightLevel));
        }

        $this->addItem($id, $name, 64, null);
        $registry->registerBlock($state);
        BlockStateIds::get($state);
        BlockBreakInfo::register($id, new BlockBreakInfo($hardness, null, null, $defaultDrops, $drops, $xp));
        $this->blocks[$id] = [$components, $blastResistance];

        if($lightLevel > 0){
            $this->blockLightLevels[$id] = $lightLevel;
        }

        if($onInteract !== null){
            $this->blockInteractHandlers[$id] = $onInteract;
        }
    }

    public function getBlastResistance(string $id) : ?float{
        return $this->blocks[$id][1] ?? null;
    }

    /**
     * @param array<string, string> $textures
     */
    private function createBlockMaterials(array $textures) : CompoundTag{
        $materials = new CompoundTag();

        foreach($textures as $face => $texture){
            if(($face !== "*" && !in_array($face, self::BLOCK_FACES, true)) || !is_string($texture) ||
                $texture === "" || strlen($texture) > Item::MAX_TEXT_LENGTH){
                throw new InvalidArgumentException("Invalid custom block face or texture");
            }

            $materials->setTag($face, new CompoundTag()
                ->setString("texture", $texture)
                ->setString("render_method", "opaque")
                ->setFloat("ambient_occlusion", 1.0)
                ->setByte("packed_bools", 1));
        }

        if(!isset($textures["*"]) && count($textures) !== count(self::BLOCK_FACES)){
            throw new InvalidArgumentException("Custom blocks need a fallback texture or textures for all six faces");
        }

        return $materials;
    }

    /**
     * The factory must construct a Mob with the registered network type identifier.
     *
     * @param Closure(World, Vector3, float) : Mob $factory
     * @param (Closure(PlayerInteractEntityEvent) : bool)|null $onInteract
     * @param list<Item>|null $drops custom drops, or null to use the mob's drops
     */
    public function registerEntity(string $id, Closure $factory, string $baseId = "", ?string $spawnEggIcon = null, ?string $spawnEggName = null,
        ?Closure $onInteract = null, string $interactText = "action.interact.talk", ?array $drops = null, ?int $xp = null) : void{
        $this->checkId($id);
        $actors = $this->server->getActorIdentifierRegistry();

        if($actors->get($id) !== null || EntityFactory::isRegistered($id)){
            throw new InvalidArgumentException("Entity {$id} is already registered");
        }

        if($xp !== null && $xp < 0){
            throw new InvalidArgumentException("Invalid custom entity experience for {$id}");
        }

        $drops = $drops === null ? null : $this->copyDrops($drops, $spawnEggIcon === null ? null : $id . "_spawn_egg");
        $used = array_column($actors->getAll(), "runtimeId");
        $runtimeId = 10000;

        while(in_array($runtimeId, $used, true)){
            ++$runtimeId;
        }

        $actor = new ActorIdentifier($id, $runtimeId, $baseId, $spawnEggIcon !== null, true);

        if($spawnEggIcon !== null){
            $eggId = $id . "_spawn_egg";
            $this->checkId($eggId);
            $this->addItem($eggId, $spawnEggName ?? ItemNames::fromId($id) . " Spawn Egg", 64, $spawnEggIcon, entity: $id);
        }

        $actors->register($actor);
        EntityFactory::register($id, static function(World $world, Vector3 $position, float $yaw) use($id, $factory, $drops, $xp) : Mob{
            $mob = $factory($world, $position, $yaw);

            if(!$mob instanceof Mob){
                throw new LogicException("Entity factory for {$id} must return a Mob");
            }

            if($mob->getNetworkTypeId() !== $id){
                $mob->close();
                throw new LogicException("Entity factory for {$id} returned a different network type");
            }

            $mob->setRegisteredDeathRewards($drops, $xp);
            return $mob;
        });

        if($onInteract !== null){
            $this->entityInteractions[$id] = [$onInteract, $interactText];
        }
    }

    /**
     * @internal
     * @return (Closure(PlayerItemUseEvent) : void)|null
     */
    public function getItemUseHandler(string $id) : ?Closure{
        return $this->itemUseHandlers[$id] ?? null;
    }

    /**
     * @internal
     * @return (Closure(PlayerInteractEvent) : bool)|null
     */
    public function getItemUseOnHandler(string $id) : ?Closure{
        return $this->itemUseOnHandlers[$id] ?? null;
    }

    /**
     * @internal
     */
    public function getItemCooldownTicks(string $id) : int{
        return $this->itemCooldowns[$id] ?? 0;
    }

    /**
     * @internal
     */
    public function interactWithBlock(PlayerInteractEvent $event) : bool{
        $handler = $this->blockInteractHandlers[$event->getBlock()->getName()] ?? null;
        return $handler !== null && $handler($event);
    }

    /**
     * @internal
     * @return array<string, int>
     */
    public function getBlockLightLevels() : array{
        return $this->blockLightLevels;
    }

    /**
     * @internal
     */
    public function interactWithEntity(PlayerInteractEntityEvent $event) : bool{
        $handler = $this->entityInteractions[$event->getEntity()->getNetworkTypeId()][0] ?? null;
        return $handler !== null && $handler($event);
    }

    /**
     * @internal
     */
    public function getEntityInteractText(string $id) : ?string{
        return $this->entityInteractions[$id][1] ?? null;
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

        foreach($this->blocks as $id => [$components]){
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

    /**
     * @param list<Item> $drops
     * @return list<Item>
     */
    private function copyDrops(array $drops, ?string $pendingItem) : array{
        $dictionary = $this->server->getItemTypeDictionary();
        $items = [];

        foreach($drops as $item){
            if(!$item instanceof Item || $item->isNull() || $item->getCount() > $item->getMaxStackSize() ||
                ($item->getId() !== $pendingItem && $dictionary->getRuntimeId($item->getId()) === null)){
                throw new InvalidArgumentException("Custom drops need registered, non-empty item stacks");
            }

            $items[] = clone $item;
        }

        return $items;
    }

    private function addItem(string $id, string $name, int $stackSize, ?string $icon, int $durability = 0, ?int $attackDamage = null, bool $handheld = false,
        ?string $entity = null, int $cooldownTicks = 0) : void{
        $dictionary = $this->server->getItemTypeDictionary();

        if($dictionary->getRuntimeId($id) !== null || $name === "" || strlen($name) > Item::MAX_TEXT_LENGTH ||
            $stackSize < 1 || $stackSize > 64 || $durability < 0 || $durability > 0x7fffffff ||
            ($attackDamage !== null && ($attackDamage < 0 || $attackDamage > 127)) ||
            ($icon !== null && ($icon === "" || strlen($icon) > Item::MAX_TEXT_LENGTH))){
            throw new InvalidArgumentException("Invalid custom item definition for {$id}");
        }

        if($durability > 0){
            $stackSize = 1;
        }

        $properties = new CompoundTag()->setInt("max_stack_size", $stackSize);

        if($handheld){
            $properties->setByte("hand_equipped", 1);
        }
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

        if($durability > 0){
            $components->setTag("minecraft:durability", new CompoundTag()
                ->setInt("max_durability", $durability)
                ->setTag("damage_chance", new CompoundTag()->setInt("min", 1)->setInt("max", 1)));
        }

        if($attackDamage !== null){
            $properties->setInt("damage", $attackDamage);
            $components->setTag("minecraft:damage", new CompoundTag()->setByte("value", $attackDamage));
        }

        if($cooldownTicks > 0){
            $components->setTag("minecraft:cooldown", new CompoundTag()->setString("category", $id)->setFloat("duration", $cooldownTicks / 20));
        }

        if($entity !== null){
            $components->setTag("minecraft:entity_placer", new CompoundTag()
                ->setString("entity", $entity)
                ->setTag("use_on", new ListTag([], Tag::TAG_STRING))
                ->setTag("dispense_on", new ListTag([], Tag::TAG_STRING)));
        }

        $dictionary->register($id, $components);
        ItemProperties::register($id, $name, $stackSize, $durability, $attackDamage);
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