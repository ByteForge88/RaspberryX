<?php

declare(strict_types=1);

namespace raspberry\entity;

use raspberry\entity\animal\Axolotl;
use raspberry\entity\animal\Chicken;
use raspberry\entity\animal\Cod;
use raspberry\entity\animal\Cow;
use raspberry\entity\animal\Frog;
use raspberry\entity\animal\Mooshroom;
use raspberry\entity\animal\Pig;
use raspberry\entity\animal\Pufferfish;
use raspberry\entity\animal\Salmon;
use raspberry\entity\animal\Sheep;
use raspberry\entity\animal\Tadpole;
use raspberry\entity\animal\TropicalFish;
use raspberry\entity\golem\SnowGolem;
use raspberry\entity\monster\Zombie;
use raspberry\entity\monster\Husk;
use raspberry\entity\monster\Drowned;
use raspberry\entity\monster\Enderman;
use raspberry\entity\monster\Ghast;
use raspberry\entity\monster\Slime;
use raspberry\entity\monster\Witch;
use raspberry\entity\monster\Silverfish;
use raspberry\entity\monster\Endermite;
use raspberry\entity\monster\Skeleton;
use raspberry\entity\monster\Stray;
use raspberry\entity\monster\Creeper;
use raspberry\entity\monster\Spider;
use raspberry\entity\monster\CaveSpider;
use raspberry\entity\object\ItemEntity;
use raspberry\entity\projectile\ThrownTrident;
use raspberry\entity\object\Boat;
use raspberry\entity\object\ChestBoat;
use raspberry\entity\object\Minecart;
use raspberry\entity\object\ChestMinecart;
use raspberry\entity\object\HopperMinecart;
use raspberry\entity\object\TNTMinecart;
use raspberry\entity\object\ExperienceOrb;
use raspberry\entity\object\Painting;
use raspberry\entity\object\Cushion;

use raspberry\item\ItemIds;

use raspberry\math\Vector3;

use raspberry\nbt\tag\CompoundTag;

use raspberry\world\Position;
use raspberry\world\World;

use Closure;
use InvalidArgumentException;

use function array_keys;
use function is_finite;
use function str_ends_with;
use function strlen;
use function substr;

class EntityFactory{

    private const string SPAWN_EGG = "_spawn_egg";

    /** @var array<string, Closure(World, Vector3, float) : Mob>|null */
    private static ?array $mobs = null;

    private function __construct(){
    }

    /**
     * @return array<string, Closure(World, Vector3, float) : Mob>
     */
    private static function mobs() : array{
        return self::$mobs ??= [
            EntityIds::COD => fn(World $world, Vector3 $position, float $yaw) : Mob => new Cod($world, $position, $yaw),
            EntityIds::SALMON => fn(World $world, Vector3 $position, float $yaw) : Mob => new Salmon($world, $position, $yaw),
            EntityIds::PUFFERFISH => fn(World $world, Vector3 $position, float $yaw) : Mob => new Pufferfish($world, $position, $yaw),
            EntityIds::TROPICALFISH => fn(World $world, Vector3 $position, float $yaw) : Mob => new TropicalFish($world, $position, $yaw),
            EntityIds::AXOLOTL => fn(World $world, Vector3 $position, float $yaw) : Mob => new Axolotl($world, $position, $yaw),
            EntityIds::TADPOLE => fn(World $world, Vector3 $position, float $yaw) : Mob => new Tadpole($world, $position, $yaw),
            EntityIds::FROG => fn(World $world, Vector3 $position, float $yaw) : Mob => new Frog($world, $position, $yaw),
            EntityIds::CHICKEN => fn(World $world, Vector3 $position, float $yaw) : Mob => new Chicken($world, $position, $yaw),
            EntityIds::COW => fn(World $world, Vector3 $position, float $yaw) : Mob => new Cow($world, $position, $yaw),
            EntityIds::MOOSHROOM => fn(World $world, Vector3 $position, float $yaw) : Mob => new Mooshroom($world, $position, $yaw),
            EntityIds::PIG => fn(World $world, Vector3 $position, float $yaw) : Mob => new Pig($world, $position, $yaw),
            EntityIds::SHEEP => fn(World $world, Vector3 $position, float $yaw) : Mob => new Sheep($world, $position, $yaw),
            EntityIds::SNOW_GOLEM => fn(World $world, Vector3 $position, float $yaw) : Mob => new SnowGolem($world, $position, $yaw),
            EntityIds::ZOMBIE => fn(World $world, Vector3 $position, float $yaw) : Mob => new Zombie($world, $position, $yaw),
            EntityIds::HUSK => fn(World $world, Vector3 $position, float $yaw) : Mob => new Husk($world, $position, $yaw),
            EntityIds::DROWNED => fn(World $world, Vector3 $position, float $yaw) : Mob => new Drowned($world, $position, $yaw),
            EntityIds::ENDERMAN => fn(World $world, Vector3 $position, float $yaw) : Mob => new Enderman($world, $position, $yaw),
            EntityIds::GHAST => fn(World $world, Vector3 $position, float $yaw) : Mob => new Ghast($world, $position, $yaw),
            EntityIds::SLIME => fn(World $world, Vector3 $position, float $yaw) : Mob => new Slime($world, $position, $yaw),
            EntityIds::WITCH => fn(World $world, Vector3 $position, float $yaw) : Mob => new Witch($world, $position, $yaw),
            EntityIds::SILVERFISH => fn(World $world, Vector3 $position, float $yaw) : Mob => new Silverfish($world, $position, $yaw),
            EntityIds::ENDERMITE => fn(World $world, Vector3 $position, float $yaw) : Mob => new Endermite($world, $position, $yaw),
            EntityIds::SPIDER => fn(World $world, Vector3 $position, float $yaw) : Mob => new Spider($world, $position, $yaw),
            EntityIds::CAVE_SPIDER => fn(World $world, Vector3 $position, float $yaw) : Mob => new CaveSpider($world, $position, $yaw),
            EntityIds::CREEPER => fn(World $world, Vector3 $position, float $yaw) : Mob => new Creeper($world, $position, $yaw),
            EntityIds::SKELETON => fn(World $world, Vector3 $position, float $yaw) : Mob => new Skeleton($world, $position, $yaw),
            EntityIds::STRAY => fn(World $world, Vector3 $position, float $yaw) : Mob => new Stray($world, $position, $yaw)
        ];
    }

    /**
     * @param Closure(World, Vector3, float) : Mob $create
     */
    public static function register(string $networkTypeId, Closure $create) : void{
        self::mobs();
        self::$mobs[$networkTypeId] = $create;
    }

    public static function isRegistered(string $networkTypeId) : bool{
        return isset(self::mobs()[$networkTypeId]);
    }

    /**
     * @return list<string>
     */
    public static function getRegistered() : array{
        return array_keys(self::mobs());
    }

    public static function create(string $networkTypeId, World $world, Vector3 $position, float $yaw = 0.0) : ?Mob{
        $create = self::mobs()[$networkTypeId] ?? null;

        return $create === null ? null : $create($world, $position, $yaw);
    }

    public static function spawn(string $networkTypeId, Position $position, float $yaw = 0.0) : ?Mob{
        if(!is_finite($position->x) || !is_finite($position->y) || !is_finite($position->z) || !is_finite($yaw)){
            throw new InvalidArgumentException("Mob spawn requires finite coordinates and yaw");
        }

        return self::create($networkTypeId, $position->getWorld(), $position, $yaw);
    }

    public static function load(World $world, CompoundTag $tag) : ?Entity{
        $name = $tag->getString("identifier", "");

        if($tag->getByte("BedrockMob", 0) === 1 && !self::isRegistered($name)){
            return null;
        }

        if($name === ItemEntity::NETWORK_ID){
            return ItemEntity::fromSave($world, $tag);
        }

        if($name === EntityIds::THROWN_TRIDENT){
            return ThrownTrident::fromSave($world, $tag);
        }

        if($name === EntityIds::XP_ORB){
            return ExperienceOrb::fromSave($world, $tag);
        }

        if($name === Painting::NETWORK_ID){
            return Painting::fromSave($world, $tag);
        }

        if($name === EntityIds::CUSHION){
            return Cushion::fromSave($world, $tag);
        }

        if($name === EntityIds::BOAT){
            return Boat::fromSave($world, $tag);
        }

        if($name === EntityIds::CHEST_BOAT){
            return ChestBoat::fromSave($world, $tag);
        }

        $cart = match($name){
            EntityIds::MINECART => Minecart::fromSave($world, $tag),
            EntityIds::CHEST_MINECART => ChestMinecart::fromSave($world, $tag),
            EntityIds::HOPPER_MINECART => HopperMinecart::fromSave($world, $tag),
            EntityIds::TNT_MINECART => TNTMinecart::fromSave($world, $tag),
            default => false
        };

        if($cart !== false){
            return $cart;
        }

        [$x, $y, $z] = [$tag->getDouble("X"), $tag->getDouble("Y"), $tag->getDouble("Z")];

        if($x === null || $y === null || $z === null || !self::isRegistered($name)){
            return null;
        }

        $mob = self::create($name, $world, new Vector3($x, $y, $z), $tag->getFloat("Yaw", 0.0));
        $mob?->load($tag);
        return $mob;
    }

    public static function getSpawnEggType(string $itemId) : ?string{
        if(!str_ends_with($itemId, self::SPAWN_EGG)){
            return null;
        }

        $name = $itemId === ItemIds::TROPICAL_FISH_SPAWN_EGG ? EntityIds::TROPICALFISH :
            substr($itemId, 0, -strlen(self::SPAWN_EGG));
        return self::isRegistered($name) ? $name : null;
    }
}