<?php

declare(strict_types=1);

namespace raspberry\block;

use raspberry\Server;

use raspberry\block\entity\Campfire;
use raspberry\block\entity\Dispenser;
use raspberry\block\entity\ShulkerBox;
use raspberry\block\entity\BlockEntityFactory;
use raspberry\block\redstone\RedstoneUpdater;

use raspberry\entity\Mob;
use raspberry\entity\animal\Pig;
use raspberry\entity\monster\Skeleton;
use raspberry\entity\monster\Zombie;
use raspberry\entity\object\Boat;
use raspberry\entity\object\Cart;
use raspberry\entity\object\ChestBoat;
use raspberry\entity\object\ThrownPotion;
use raspberry\entity\projectile\Arrow;
use raspberry\entity\projectile\Egg;
use raspberry\entity\projectile\ExperienceBottle;
use raspberry\entity\projectile\FireworkRocket;
use raspberry\entity\projectile\SmallFireball;
use raspberry\entity\projectile\Snowball;
use raspberry\entity\projectile\Throwable;
use raspberry\entity\projectile\WindCharge;
use raspberry\entity\projectile\ThrownTrident;

use raspberry\event\block\BlockIgniteEvent;
use raspberry\event\entity\ProjectileLaunchEvent;

use raspberry\inventory\ArmorInventory;

use raspberry\item\AquaticBucket;
use raspberry\item\Durability;
use raspberry\item\Item;
use raspberry\item\ItemIds;

use raspberry\math\Facing;
use raspberry\math\Vector3;

use raspberry\network\mcpe\protocol\LevelEventPacket;
use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\types\LevelEvent;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use raspberry\player\GameMode;
use raspberry\player\Player;

use raspberry\world\Chunk;
use raspberry\world\Dimension;
use raspberry\world\GameRules;
use raspberry\world\World;
use raspberry\world\biome\ClimateVariant;
use raspberry\world\liquid\LiquidEngine;

use JsonException;

use function cos;
use function in_array;
use function log;
use function mt_getrandmax;
use function mt_rand;
use function preg_match;
use function sqrt;

class Dispensing{

    /** blocks a liquid or a shulker box can be put in */
    private const string REPLACEABLE = '/^minecraft:(air|flowing_water|flowing_lava|fire|soul_fire|short_grass|short_dry_grass|fern|deadbush|bush|vine|glow_lichen|seagrass|snow_layer|structure_void|crimson_roots|warped_roots|nether_sprouts|leaf_litter)$/D';

    private const string FIRE_TARGETS = '/^minecraft:(air|(short|tall)_(dry_)?grass|fern|large_fern|deadbush|bush|vine|\w+_sapling|' .
        'dandelion|poppy|blue_orchid|allium|azure_bluet|\w+_tulip|oxeye_daisy|cornflower|lily_of_the_valley|wither_rose|torchflower)$/D';

    private const array FILLED_BUCKETS = [
        ItemIds::WATER_BUCKET => [BlockIds::WATER, LevelSoundEvent::BUCKET_EMPTY_WATER],
        ItemIds::LAVA_BUCKET => [BlockIds::LAVA, LevelSoundEvent::BUCKET_EMPTY_LAVA],
        ItemIds::POWDER_SNOW_BUCKET => [BlockIds::POWDER_SNOW, LevelSoundEvent::BUCKET_EMPTY_POWDER_SNOW]
    ];

    private const float ARROW_SPEED = 1.1;
    private const float ARROW_SPREAD = 0.145;
    private const float TRIDENT_SPEED = 4.0;
    private const float TRIDENT_SPREAD = 0.03;
    private const float FIRE_CHARGE_SPREAD = 0.11;
    private const float BOTTLE_SPREAD = 0.08;

    private function __construct(){
    }

    /**
     * Fires one of $item out of a dispenser. Returns what is left of the stack, null when
     * nothing happened.
     *
     * @throws JsonException
     */
    public static function dispense(World $world, Dispenser $dispenser, Item $item, int $facing) : ?Item{
        [$dx, $dy, $dz] = Facing::offset($facing);
        [$x, $y, $z] = [$dispenser->getX() + $dx, $dispenser->getY() + $dy, $dispenser->getZ() + $dz];
        $id = $item->getId();
        $egg = Egg::getVariant($id);
        $firework = $id === ItemIds::FIREWORK_ROCKET;
        $shootsProjectile = $id === ItemIds::ARROW || $id === ItemIds::SNOWBALL || $id === ItemIds::EXPERIENCE_BOTTLE || $id === ItemIds::FIRE_CHARGE ||
            $id === ItemIds::TRIDENT || $id === ItemIds::WIND_CHARGE || $egg !== null;

        if($y < Chunk::MIN_Y || $y > Chunk::MAX_Y || !$world->isChunkLoaded($x >> 4, $z >> 4)){
            return null;
        }

        $cart = Cart::getClassForItem($id);
        $chestVariant = ChestBoat::variantOf($id);
        $boatVariant = $chestVariant ?? Boat::variantOf($id);
        $boat = $chestVariant !== null ? ChestBoat::class : Boat::class;

        $result = match(true){
            $id === ItemIds::CARVED_PUMPKIN, preg_match('/^minecraft:(\w+_head|\w+_skull)$/D', $id) === 1 => self::equip($world, $item, $x, $y, $z),
            ArmorInventory::getSlotFor($id) !== null => self::equip($world, $item, $x, $y, $z) ?? self::dropOne($world, $dispenser, $item, $facing),
            isset(self::FILLED_BUCKETS[$id]) || AquaticBucket::isBucket($id) => self::emptyBucket($world, $item, $x, $y, $z) ?? self::dropOne($world, $dispenser, $item, $facing),
            $id === ItemIds::BUCKET => self::fillBucket($world, $dispenser, $item, $x, $y, $z) ?? self::dropOne($world, $dispenser, $item, $facing),
            $id === ItemIds::BONE_MEAL => BoneMeal::grow($world, $x, $y, $z) ? $item->setCount($item->getCount() - 1) : null,
            preg_match('/^minecraft:\w+_shulker_box$/D', $id) === 1 => self::placeShulkerBox($world, $item, $x, $y, $z, $facing),
            $id === ItemIds::FLINT_AND_STEEL => self::ignite($world, $dispenser, $item, $x, $y, $z),
            $id === ItemIds::SADDLE => self::saddlePig($world, $item, $x, $y, $z) ?? self::dropOne($world, $dispenser, $item, $facing),
            $firework => self::shootFirework($world, $dispenser, $item, $facing),
            $shootsProjectile => self::shootProjectile($world, $dispenser, $item, $facing, $egg),
            $id === ItemIds::SPLASH_POTION, $id === ItemIds::LINGERING_POTION => self::shootPotion($world, $dispenser, $item, $facing),
            $cart !== null && self::placeCart($world, $x, $y, $z, $facing, $cart),
            $boatVariant !== null && self::placeBoat($world, $x, $y, $z, $facing, $boat, $boatVariant) => $item->setCount($item->getCount() - 1),
            default => self::dropOne($world, $dispenser, $item, $facing)
        };

        if($result !== null){
            [$sx, $sy, $sz] = [$dispenser->getX(), $dispenser->getY(), $dispenser->getZ()];
            if($shootsProjectile){
                $sound = $id === ItemIds::FIRE_CHARGE ? LevelEvent::SOUND_BLAZE_FIREBALL : LevelEvent::SOUND_LAUNCH;
                $world->broadcastPacket($sx, $sz, LevelEventPacket::create($sound, $sx + 0.5, $sy + 0.5, $sz + 0.5));
            }elseif(!$firework){
                self::playClickSound($world, $sx, $sy, $sz);
            }

            $smokeX = $sx + 0.5 + ($firework ? 0.7 * $dx : 0.0);
            $smokeY = $sy + ($firework ? 0.3 + 0.7 * $dy : 0.5);
            $smokeZ = $sz + 0.5 + ($firework ? 0.7 * $dz : 0.0);
            $world->broadcastPacket($x, $z, LevelEventPacket::create(LevelEvent::PARTICLES_SHOOT, $smokeX, $smokeY, $smokeZ, ($dx + 1) + ($dz + 1) * 3));
        }

        return $result;
    }

    /**
     * Throws $item out of the front of the block at x y z (a dispenser, dropper or crafter).
     */
    public static function drop(World $world, int $x, int $y, int $z, Item $item, int $facing) : void{
        [$dx, $dy, $dz] = Facing::offset($facing);
        $position = new Vector3(
            $x + 0.5 + 0.7 * $dx,
            $y + 0.5 + 0.7 * $dy - ($dy === 0 ? 0.15625 : 0.125),
            $z + 0.5 + 0.7 * $dz
        );
        $speed = self::random() * 0.1 + 0.2;
        $spread = 0.0172275 * 6;

        $world->dropItem($position, $item, new Vector3(
            $dx * $speed + self::triangle($spread),
            0.2 + self::triangle($spread),
            $dz * $speed + self::triangle($spread)
        ));
    }

    public static function playClickSound(World $world, int $x, int $y, int $z) : void{
        $world->broadcastPacket($x, $z, LevelEventPacket::create(LevelEvent::SOUND_CLICK, $x + 0.5, $y + 0.5, $z + 0.5, 1000));
    }

    public static function playFailSound(World $world, int $x, int $y, int $z) : void{
        $world->broadcastPacket($x, $z, LevelEventPacket::create(LevelEvent::SOUND_CLICK_FAIL, $x + 0.5, $y + 0.5, $z + 0.5, 1200));
    }

    private static function shootFirework(World $world, Dispenser $dispenser, Item $item, int $facing) : ?Item{
        $center = new Vector3($dispenser->getX() + 0.5, $dispenser->getY() + 0.5, $dispenser->getZ() + 0.5);
        $rocket = FireworkRocket::fromDispenser($world, $center, $item, $facing);
        return ProjectileLaunchEvent::launch($rocket, $dispenser) ? $item->setCount($item->getCount() - 1) : null;
    }

    private static function shootProjectile(World $world, Dispenser $dispenser, Item $item, int $facing, ?ClimateVariant $egg) : ?Item{
        [$dx, $dy, $dz] = Facing::offset($facing);
        $id = $item->getId();
        $lift = $dy === 0 && $id !== ItemIds::FIRE_CHARGE;
        $aimY = $lift ? 0.1 : $dy;
        $position = new Vector3($dispenser->getX() + 0.5 + 0.7 * $dx, $dispenser->getY() + 0.3 + 0.7 * $dy, $dispenser->getZ() + 0.5 + 0.7 * $dz);
        $speed = match($id){
            ItemIds::ARROW => self::ARROW_SPEED,
            ItemIds::EXPERIENCE_BOTTLE => ExperienceBottle::VELOCITY,
            ItemIds::FIRE_CHARGE => SmallFireball::VELOCITY,
            ItemIds::WIND_CHARGE => WindCharge::DISPENSER_VELOCITY,
            ItemIds::TRIDENT => self::TRIDENT_SPEED,
            default => Throwable::VELOCITY
        } / ($lift ? sqrt(1.01) : 1.0);
        $motion = new Vector3($dx * $speed, $aimY * $speed, $dz * $speed);

        if($id === ItemIds::ARROW){
            $spread = self::ARROW_SPREAD;
            $motion = $motion->add(self::projectileSpread($spread), self::projectileSpread($spread), self::projectileSpread($spread));
            $projectile = new Arrow($world, $position, $motion, null, Arrow::PICKUP_ANY, spawn: false);

            if($item->getMeta() > 0){
                $projectile->setPotion($item->getMeta() - 1, allowWater: true);
            }
        }elseif($egg !== null){
            $projectile = new Egg($world, $position, $motion, null, $egg, spawn: false);
        }elseif($id === ItemIds::EXPERIENCE_BOTTLE){
            $projectile = new ExperienceBottle($world, $position, self::getBottleMotion($dx, $dy, $dz, $speed), null, spawn: false);
        }elseif($id === ItemIds::TRIDENT){
            $spread = self::TRIDENT_SPREAD;
            $motion = $motion->add(self::projectileSpread($spread), self::projectileSpread($spread), self::projectileSpread($spread));
            $projectile = new ThrownTrident($world, $position, $motion, null, (clone $item)->setCount(1), spawn: false);
        }elseif($id === ItemIds::WIND_CHARGE){
            $spread = 0.025;
            $motion = $motion->add(self::projectileSpread($spread), self::projectileSpread($spread), self::projectileSpread($spread));
            $projectile = new WindCharge($world, $position, $motion, null, spawn: false);
        }elseif($id === ItemIds::FIRE_CHARGE){
            $spread = self::FIRE_CHARGE_SPREAD;
            $motion = $motion->add(self::projectileSpread($spread), self::projectileSpread($spread), self::projectileSpread($spread));
            $projectile = new SmallFireball($world, $position, $motion, null, spawn: false);
        }else{
            $projectile = new Snowball($world, $position, $motion, null, spawn: false);
        }

        return ProjectileLaunchEvent::launch($projectile, $dispenser) ? $item->setCount($item->getCount() - 1) : null;
    }

    private static function projectileSpread(float $spread) : float{
        $sample = (mt_rand() + 1.0) / (mt_getrandmax() + 1.0);
        return sqrt(-2.0 * log($sample)) * cos(2.0 * M_PI * self::random()) * $spread;
    }

    private static function shootPotion(World $world, Dispenser $dispenser, Item $item, int $facing) : ?Item{
        [$dx, $dy, $dz] = Facing::offset($facing);
        $speed = ThrownPotion::VELOCITY / ($dy === 0 ? sqrt(1.01) : 1.0);
        $position = new Vector3($dispenser->getX() + 0.5 + 0.7 * $dx, $dispenser->getY() + 0.3 + 0.7 * $dy, $dispenser->getZ() + 0.5 + 0.7 * $dz);
        $motion = self::getBottleMotion($dx, $dy, $dz, $speed);

        $potion = new ThrownPotion($world, $position, $item, $motion, null, spawn: false);
        return ProjectileLaunchEvent::launch($potion, $dispenser) ? $item->setCount($item->getCount() - 1) : null;
    }

    private static function getBottleMotion(int $dx, int $dy, int $dz, float $speed) : Vector3{
        return $dy === 0
            ? new Vector3($dx * $speed + self::triangle(self::BOTTLE_SPREAD), $speed * 0.1, $dz * $speed + self::triangle(self::BOTTLE_SPREAD))
            : new Vector3(0.0, $dy * $speed, 0.0);
    }

    private static function dropOne(World $world, Dispenser $dispenser, Item $item, int $facing) : Item{
        self::drop($world, $dispenser->getX(), $dispenser->getY(), $dispenser->getZ(), (clone $item)->setCount(1), $facing);

        return $item->setCount($item->getCount() - 1);
    }

    /** @param class-string<Cart> $cart */
    private static function placeCart(World $world, int $x, int $y, int $z, int $facing, string $cart) : bool{
        $target = $world->getBlock($x, $y, $z)->getName();

        if(!Rails::isRail($target)){
            if($target !== BlockIds::AIR || !Rails::isRailAt($world, $x, $y - 1, $z)){
                return false;
            }

            --$y;
        }

        [$dx, , $dz] = Facing::offset($facing);
        new $cart($world, new Vector3($x + 0.5 + 0.125 * $dx, $y + 0.15, $z + 0.5 + 0.125 * $dz));
        return true;
    }

    /** @param class-string<Boat> $boat */
    private static function placeBoat(World $world, int $x, int $y, int $z, int $facing, string $boat, int $variant) : bool{
        $target = $world->getBlock($x, $y, $z);

        if(!LiquidEngine::isWater($target) && ($target->getName() !== BlockIds::AIR || $y === Chunk::MIN_Y || !LiquidEngine::isWater($world->getBlock($x, $y - 1, $z)))){
            return false;
        }

        [$dx, , $dz] = Facing::offset($facing);

        //downward launches start with the hull below the dispenser and slightly south of its center
        $position = $facing === Facing::DOWN
            ? new Vector3($x + 0.5, $y + 1.0 - Boat::HEIGHT, $z + 0.7)
            : new Vector3($x + 0.5 + 0.5 * $dx, $y + 0.925, $z + 0.5 + 0.5 * $dz);

        if(!$world->isChunkLoaded($position->getChunkX(), $position->getChunkZ())){
            return false;
        }

        $yaw = match($facing){
            Facing::NORTH => -90.0,
            Facing::SOUTH => 90.0,
            Facing::WEST => -180.0,
            default => 0.0
        };

        new $boat($world, $position, $yaw, $variant);
        return true;
    }

    /**
     * Puts armor on a player or headgear on a zombie or skeleton standing in front with a free slot.
     */
    private static function equip(World $world, Item $item, int $x, int $y, int $z) : ?Item{
        $slot = ArmorInventory::getSlotFor($item->getId());

        if($slot === null){
            return null;
        }

        foreach($world->getPlayers() as $player){
            if(!self::isInBlock($player, $x, $y, $z) || !$player->getArmorInventory()->getItem($slot)->isNull()){
                continue;
            }

            $player->getArmorInventory()->setItem($slot, (clone $item)->setCount(1));
            $player->broadcastArmor();

            $position = $player->getPosition();
            $world->broadcastPacket($x, $z, LevelSoundEventPacket::create(LevelSoundEvent::ARMOR_EQUIP_GENERIC, $position->x, $position->y, $position->z));

            return $item->setCount($item->getCount() - 1);
        }

        if($slot === ArmorInventory::SLOT_HEAD){
            foreach($world->getEntities() as $entity){
                if((!$entity instanceof Zombie && !$entity instanceof Skeleton) || !self::isInBlock($entity, $x, $y, $z) || $entity->getHeadItem() !== null){
                    continue;
                }

                $entity->setHeadItem((clone $item)->setCount(1));
                $position = $entity->getPosition();
                $world->broadcastPacket($x, $z, LevelSoundEventPacket::create(LevelSoundEvent::ARMOR_EQUIP_GENERIC, $position->x, $position->y, $position->z));

                return $item->setCount($item->getCount() - 1);
            }
        }

        return null;
    }

    private static function saddlePig(World $world, Item $item, int $x, int $y, int $z) : ?Item{
        foreach($world->getEntities() as $entity){
            if($entity instanceof Pig && !$entity->isBaby() && !$entity->isSaddled() && self::isInBlock($entity, $x, $y, $z)){
                $entity->setSaddled(true);
                $entity->playSound(LevelSoundEvent::SADDLE);
                return $item->setCount($item->getCount() - 1);
            }
        }

        return null;
    }

    private static function isInBlock(Player|Mob $entity, int $x, int $y, int $z) : bool{
        if($entity instanceof Player ? $entity->isDead() || $entity->getGameMode() === GameMode::SPECTATOR : !$entity->isAlive() || $entity->isClosed()){
            return false;
        }

        $position = $entity->getPosition();
        $halfWidth = $entity->getWidth() / 2;

        return $position->x + $halfWidth > $x && $position->x - $halfWidth < $x + 1 &&
            $position->y + $entity->getHeight() > $y && $position->y < $y + 1 &&
            $position->z + $halfWidth > $z && $position->z - $halfWidth < $z + 1;
    }

    /**
     * Empties a filled bucket in front and leaves an empty bucket.
     */
    private static function emptyBucket(World $world, Item $item, int $x, int $y, int $z) : ?Item{
        $target = $world->getBlock($x, $y, $z);
        $name = $target->getName();
        $aquatic = AquaticBucket::isBucket($item->getId());
        [$block, $sound] = $aquatic ? [BlockIds::WATER, LevelSoundEvent::BUCKET_EMPTY_FISH] : self::FILLED_BUCKETS[$item->getId()];
        $water = $block === BlockIds::WATER;
        $waterlog = $water && !$aquatic && Buckets::canFillBlock($world, $x, $y, $z, $target);
        $netherWater = $water && $world->getDimension() === Dimension::NETHER;
        $wash = $water && (
            in_array($name, [BlockIds::COCOA, BlockIds::LEAF_LITTER, BlockIds::PINK_PETALS, BlockIds::WILDFLOWERS, BlockIds::FROG_SPAWN], true) ||
            (!$waterlog && BlockSupport::needsSupport($target) && LiquidEngine::canReplace($target))
        );

        if(!$waterlog && !$wash && !($water && LiquidEngine::isWater($target)) &&
            preg_match(self::REPLACEABLE, $name) !== 1 && !($netherWater && LiquidEngine::canReplace($target))){
            return null;
        }

        if($netherWater){
            Buckets::evaporateWater($world, $x, $y, $z);

            if($aquatic){
                AquaticBucket::release($world, $x, $y, $z, $item);
            }

            return new Item(ItemIds::BUCKET);
        }

        $state = Server::getInstance()->getBlockStateRegistry()->getDefaultState($block);

        if($waterlog && !$wash){
            $world->setSecondaryBlock($x, $y, $z, $state);
        }else{
            $world->setBlock($x, $y, $z, $state);

            if($wash && $world->getGameRules()->getBool(GameRules::DO_TILE_DROPS)){
                foreach(BlockLoot::getWaterDrops($target) as $drop){
                    $world->dropItem(new Vector3($x + 0.5, $y + 0.5, $z + 0.5), $drop);
                }
            }
        }

        if($aquatic){
            AquaticBucket::release($world, $x, $y, $z, $item);
        }

        $world->broadcastPacket($x, $z, LevelSoundEventPacket::create($sound, $x + 0.5, $y + 0.5, $z + 0.5));

        return new Item(ItemIds::BUCKET);
    }

    /**
     * Scoops up a water or lava source, or powder snow, in front.
     */
    private static function fillBucket(World $world, Dispenser $dispenser, Item $item, int $x, int $y, int $z) : ?Item{
        $block = $world->getBlock($x, $y, $z);
        $waterlogged = LiquidEngine::isWaterSource($world->getSecondaryBlock($x, $y, $z));

        [$filled, $sound] = match(true){
            $waterlogged || Buckets::isWaterSource($block) => [ItemIds::WATER_BUCKET, LevelSoundEvent::BUCKET_FILL_WATER],
            Buckets::isSource($block, BlockIds::LAVA, BlockIds::FLOWING_LAVA) => [ItemIds::LAVA_BUCKET, LevelSoundEvent::BUCKET_FILL_LAVA],
            $block->getName() === BlockIds::POWDER_SNOW => [ItemIds::POWDER_SNOW_BUCKET, LevelSoundEvent::BUCKET_FILL_POWDER_SNOW],
            default => [null, null]
        };

        if($filled === null){
            return null;
        }

        Buckets::drain($world, $x, $y, $z, $block, $waterlogged);

        $world->broadcastPacket($x, $z, LevelSoundEventPacket::create($sound, $x + 0.5, $y + 0.5, $z + 0.5));

        if($item->getCount() === 1){
            return new Item($filled);
        }

        //the full bucket goes back in, or out the front when there is no room
        foreach($dispenser->getInventory()->addItem(new Item($filled)) as $left){
            $world->dropItem(new Vector3($x + 0.5, $y + 0.5, $z + 0.5), $left);
        }

        return $item->setCount($item->getCount() - 1);
    }

    private static function placeShulkerBox(World $world, Item $item, int $x, int $y, int $z, int $facing) : ?Item{
        $replaced = $world->getBlock($x, $y, $z);

        if(!LiquidEngine::isWater($replaced) && preg_match(self::REPLACEABLE, $replaced->getName()) !== 1){
            return null;
        }

        $state = Server::getInstance()->getBlockStateRegistry()->getDefaultState($item->getId());
        $world->setBlock($x, $y, $z, $state);

        $entity = BlockEntityFactory::create($state->getName(), $x, $y, $z);

        if($entity instanceof ShulkerBox){
            //the lid opens the way the box was fired, or up when it lands on nothing
            $below = $y - 1 >= Chunk::MIN_Y ? $world->getBlock($x, $y - 1, $z) : RedstoneUpdater::air();
            $entity->loadFromItem($item, $below->getName() === BlockIds::AIR ? $facing : Facing::UP);
            $world->addBlockEntity($entity);
        }

        $world->broadcastPacket($x, $z, LevelSoundEventPacket::create(LevelSoundEvent::PLACE, $x + 0.5, $y + 0.5, $z + 0.5, Server::getInstance()->getBlockTranslator()->getNetworkId($state)));

        return $item->setCount($item->getCount() - 1);
    }

    /**
     * Lights the block in front and applies tool wear when the dispenser uses the flint and steel.
     *
     * @throws JsonException
     */
    private static function ignite(World $world, Dispenser $dispenser, Item $item, int $x, int $y, int $z) : ?Item{
        $block = $world->getBlock($x, $y, $z);
        $name = $block->getName();

        if($name === BlockIds::TNT){
            if($world->getGameRules()->getBool(GameRules::TNT_EXPLODES)){
                TNT::ignite($world, $x, $y, $z);
            }else{
                // Bedrock still removes the block when the rule suppresses priming.
                $world->setBlock($x, $y, $z, RedstoneUpdater::air());
            }
        }elseif(preg_match(self::FIRE_TARGETS, $name) === 1 && !LiquidEngine::isWater($world->getSecondaryBlock($x, $y, $z))){
            if(!Fire::canSurviveAt($world, $x, $y, $z) && !NetherPortals::wouldLight($world, $x, $y, $z)){
                // A spark in unsupported air still uses the tool.
                return Durability::wear($item, 1);
            }

            $source = new Vector3($dispenser->getX(), $dispenser->getY(), $dispenser->getZ());
            if(!BlockIgniteEvent::ignite($world, $x, $y, $z, Fire::stateAt($world, $x, $y, $z), BlockIgniteEvent::CAUSE_FLINT_AND_STEEL, source: $source)){
                return null;
            }
        }else{
            $lit = match(true){
                preg_match('/^minecraft:(\w+_)?candle(_cake)?$/D', $name) === 1 && $block->getProperty(BlockProperties::LIT) !== true &&
                    !LiquidEngine::isWaterSource($world->getSecondaryBlock($x, $y, $z)) => $block->withProperty(BlockProperties::LIT, true),
                Campfire::canLight($world, $x, $y, $z, $block) => $block->withProperty(BlockProperties::EXTINGUISHED, false),
                default => null
            };

            if($lit === null){
                return null;
            }

            $world->setBlock($x, $y, $z, $lit);
        }

        $world->broadcastPacket($x, $z, LevelSoundEventPacket::create(LevelSoundEvent::IGNITE, $x + 0.5, $y + 0.5, $z + 0.5));

        return Durability::wear($item, 1);
    }

    private static function random() : float{
        return mt_rand() / mt_getrandmax();
    }

    private static function triangle(float $spread) : float{
        return $spread * (self::random() - self::random());
    }
}