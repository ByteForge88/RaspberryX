<?php

declare(strict_types=1);

namespace raspberry\entity\object;

use raspberry\block\BlockCollision;
use raspberry\block\BlockIds;
use raspberry\block\BlockProperties;

use raspberry\entity\EntityFactory;
use raspberry\entity\EntityIds;
use raspberry\entity\Mob;
use raspberry\entity\Vehicle;
use raspberry\entity\monster\Skeleton;
use raspberry\entity\monster\Zombie;

use raspberry\item\Item;
use raspberry\item\ItemIds;

use raspberry\math\Vector3;

use raspberry\nbt\tag\CompoundTag;
use raspberry\nbt\tag\ListTag;

use raspberry\network\mcpe\protocol\types\EntityMetadata;

use raspberry\player\Player;

use raspberry\world\Chunk;
use raspberry\world\GameRules;
use raspberry\world\World;

use function abs;
use function array_search;
use function ceil;
use function count;
use function floor;
use function fmod;
use function max;

use const M_PI;

class Boat extends Vehicle{

    protected const array ITEMS = [
        ItemIds::OAK_BOAT,
        ItemIds::SPRUCE_BOAT,
        ItemIds::BIRCH_BOAT,
        ItemIds::JUNGLE_BOAT,
        ItemIds::ACACIA_BOAT,
        ItemIds::DARK_OAK_BOAT,
        ItemIds::MANGROVE_BOAT,
        ItemIds::BAMBOO_RAFT,
        ItemIds::CHERRY_BOAT,
        ItemIds::PALE_OAK_BOAT,
        ItemIds::POPLAR_BOAT
    ];

    public const int BAMBOO = 7;

    public const float WIDTH = 1.4;
    public const float HEIGHT = 0.455;

    public const float NETWORK_OFFSET = 0.375;

    public const int MAX_PASSENGERS = 2;

    private const float MAX_PASSENGER_WIDTH = 1.375;

    private const float PICKUP_MARGIN = 0.1;

    private const string BUOYANCY = '{"apply_gravity":true,"base_buoyancy":1.0,"big_wave_probability":0.03,"big_wave_speed":10.0,"drag_down_on_buoyancy_removed":0.0,"liquid_blocks":["minecraft:water","minecraft:flowing_water"],"movement_type":"waves","simulate_waves":true}';

    public const float RIDER_ROTATION_LOCK = 90.0;
    public const float RIDER_ROTATION_OFFSET = -90.0;

    private const float LAVA_DAMAGE = 4.0;

    private const int UNDERWATER_EJECT_TICKS = 60;

    private const float MAX_DRIVER_STEP = 4.0;

    private const float GRAVITY = 0.04;

    private const float PADDLE_STEP = M_PI / 8;

    private const float STEP = 0.25;

    private int $variant;

    private Vector3 $motion;

    private bool $onGround = false;

    private float $paddleLeft = 0.0;
    private float $paddleRight = 0.0;

    private int $underwaterTicks = 0;

    private bool $viewersSent = false;

    public function __construct(World $world, Vector3 $position, float $yaw, int $variant){
        $this->variant = $variant;
        $this->motion = Vector3::zero();
        $this->yaw = $yaw;

        parent::__construct($world, $position);
    }

    public static function variantOf(string $itemId) : ?int{
        $variant = array_search($itemId, static::ITEMS, true);
        return $variant === false ? null : $variant;
    }

    public static function place(World $world, Vector3 $position, float $playerYaw, int $variant) : ?static{
        if(self::boxBlocked($world, $position->x, $position->y, $position->z)){
            return null;
        }

        return new static($world, $position, fmod($playerYaw + 90.0, 360.0), $variant);
    }

    public static function fromSave(World $world, CompoundTag $tag) : ?static{
        [$x, $y, $z] = [$tag->getDouble("X"), $tag->getDouble("Y"), $tag->getDouble("Z")];
        $variant = $tag->getInt("Variant", 0) ?? 0;

        if($x === null || $y === null || $z === null || !isset(static::ITEMS[$variant])){
            return null;
        }

        $boat = new static($world, new Vector3($x, $y, $z), $tag->getFloat("Yaw", 0.0) ?? 0.0, $variant);

        foreach($tag->getListTag("Passengers")?->getValue() ?? [] as $passenger){
            if($passenger instanceof CompoundTag && EntityFactory::isRegistered($passenger->getString("identifier", ""))){
                $mob = EntityFactory::load($world, $passenger);

                if($mob instanceof Mob){
                    $boat->addMobPassenger($mob);
                }
            }
        }

        return $boat;
    }

    public function save() : ?CompoundTag{
        if($this->closed){
            return null;
        }

        $tag = new CompoundTag();
        $tag->setString("identifier", $this->getNetworkTypeId());
        $tag->setDouble("X", $this->position->x);
        $tag->setDouble("Y", $this->position->y);
        $tag->setDouble("Z", $this->position->z);
        $tag->setFloat("Yaw", $this->yaw);
        $tag->setInt("Variant", $this->variant);

        $passengers = new ListTag();

        foreach($this->passengers as $passenger){
            if($passenger instanceof Mob && ($saved = $passenger->save()) !== null){
                $passengers->push($saved);
            }
        }

        if($passengers->count() > 0){
            $tag->setTag("Passengers", $passengers);
        }

        return $tag;
    }

    public function getNetworkTypeId() : string{
        return EntityIds::BOAT;
    }

    public function getNetworkOffset() : float{
        return self::NETWORK_OFFSET;
    }

    public function getWidth() : float{
        return self::WIDTH;
    }

    public function getHeight() : float{
        return self::HEIGHT;
    }

    public function getVariant() : int{
        return $this->variant;
    }

    public function getMotion() : Vector3{
        return $this->motion;
    }

    public function setMotion(Vector3 $motion) : void{
        $this->motion = $motion;
    }

    public function isOnGround() : bool{
        return $this->onGround;
    }

    public function getMaxPassengers() : int{
        return static::MAX_PASSENGERS;
    }

    public function getRiderRotationLock() : ?float{
        return self::RIDER_ROTATION_LOCK;
    }

    public function getRiderRotationOffset() : float{
        return self::RIDER_ROTATION_OFFSET;
    }

    public function createMetadata() : EntityMetadata{
        $metadata = new EntityMetadata();
        $metadata->setFlag(EntityMetadata::FLAG_HAS_GRAVITY);
        $metadata->setFlag(EntityMetadata::FLAG_HAS_COLLISION);
        $metadata->setFlag(EntityMetadata::FLAG_STACKABLE);
        $metadata->setFlag(EntityMetadata::FLAG_COLLIDABLE);
        $metadata->setInt(EntityMetadata::KEY_HEALTH, (int) $this->damage);
        $metadata->setInt(EntityMetadata::KEY_VARIANT, $this->variant);
        $metadata->setInt(EntityMetadata::KEY_HURT_TIME, $this->hurtTime);
        $metadata->setInt(EntityMetadata::KEY_HURT_DIRECTION, $this->hurtDirection);
        $metadata->setFloat(EntityMetadata::KEY_PADDLE_TIME_LEFT, $this->paddleLeft);
        $metadata->setFloat(EntityMetadata::KEY_PADDLE_TIME_RIGHT, $this->paddleRight);
        $metadata->setFloat(EntityMetadata::KEY_SCALE, 1.0);
        $metadata->setFloat(EntityMetadata::KEY_WIDTH, self::WIDTH);
        $metadata->setFloat(EntityMetadata::KEY_HEIGHT, self::HEIGHT);
        $metadata->setByte(EntityMetadata::KEY_CONTROLLING_RIDER_SEAT, 0);
        $metadata->setByte(EntityMetadata::KEY_IS_BUOYANT, 1);
        $metadata->setString(EntityMetadata::KEY_BUOYANCY_DATA, self::BUOYANCY);
        return $metadata;
    }

    public function getSeat(Player $rider) : Vector3{
        return $this->getBoatSeat($rider);
    }

    public function getMobSeat(Mob $rider) : Vector3{
        return $this->getBoatSeat($rider);
    }

    protected function getBoatSeat(Player|Mob $rider) : Vector3{
        $y = $this->variant === self::BAMBOO ? 0.1 : -0.2;

        if(count($this->passengers) < 2){
            return new Vector3(0.0, $y, 0.0);
        }

        return new Vector3($this->passengers[0] === $rider ? 0.2 : -0.6, $y, 0.0);
    }

    public function getMobSeatRotationOffset(Mob $rider) : float{
        if(count($this->passengers) === 1 && $this->getMaxPassengers() === 2){
            return self::RIDER_ROTATION_OFFSET;
        }

        return match($rider->getNetworkTypeId()){
            EntityIds::CREEPER, EntityIds::ENDERMAN, EntityIds::SLIME, EntityIds::WITCH,
            EntityIds::ZOMBIE, EntityIds::HUSK, EntityIds::DROWNED, EntityIds::SKELETON, EntityIds::STRAY => self::RIDER_ROTATION_OFFSET,
            default => 0.0
        };
    }

    protected function getMobRidingYOffset(Mob $rider) : float{
        return $rider instanceof Zombie || $rider instanceof Skeleton ? -0.5 : 0.0;
    }

    public function canBoard(Player $player) : bool{
        return parent::canBoard($player) && !$this->isUnderwater();
    }

    public function getInteractText(Player $player) : string{
        return $this->canBoard($player) ? "action.interact.ride.boat" : "";
    }

    public function interact(Player $player) : void{
        if(!$player->isSneaking()){
            $this->addPassenger($player);
        }
    }

    public function destroy(bool $drop) : void{
        if($this->closed){
            return;
        }

        $this->removePassengers(true);

        if($drop && $this->world->getGameRules()->getBool(GameRules::DO_ENTITY_DROPS)){
            $this->world->dropItem($this->position->add(0, 0.5, 0), new Item(static::ITEMS[$this->variant]));
        }

        $this->close();
    }

    public function moveByDriver(Player $driver, Vector3 $position, float $yaw, bool $paddleLeft, bool $paddleRight) : bool{
        if($this->closed || $this->getDriver() !== $driver){
            return false;
        }

        if($position->distanceSquared($this->position) > self::MAX_DRIVER_STEP * self::MAX_DRIVER_STEP || $position->y < Chunk::MIN_Y - 64){
            $driver->getNetworkSession()->moveEntity($this, true);
            return false;
        }

        $this->motion = new Vector3($position->x - $this->position->x, $position->y - $this->position->y, $position->z - $this->position->z);
        $this->setPosition($position);
        $this->setRotation($yaw, 0.0);

        foreach($this->viewers as $viewer){
            if($viewer !== $driver){
                $viewer->getNetworkSession()->moveEntity($this);
            }
        }

        $left = $paddleLeft ? $this->paddleLeft + self::PADDLE_STEP : 0.0;
        $right = $paddleRight ? $this->paddleRight + self::PADDLE_STEP : 0.0;

        if($left !== $this->paddleLeft || $right !== $this->paddleRight){
            $this->paddleLeft = $left;
            $this->paddleRight = $right;
            $this->broadcastMetadata($driver);
        }

        $this->updatePassengers();
        return true;
    }

    public function tick(int $currentTick) : void{
        if($this->closed){
            return;
        }

        if($this->position->y < Chunk::MIN_Y - 64){
            $this->close();
            return;
        }

        if(!$this->world->isChunkLoaded($this->position->getChunkX(), $this->position->getChunkZ())){
            return;
        }

        if(!$this->viewersSent || $currentTick % 20 === 0){
            $this->viewersSent = true;
            $this->updateViewers();
        }

        $this->dropLostPassengers();
        $changed = $this->recover();

        if($this->isInLava()){
            $this->hurt(self::LAVA_DAMAGE);

            if($this->closed){
                return;
            }
        }

        if($this->isUnderwater()){
            if(++$this->underwaterTicks >= self::UNDERWATER_EJECT_TICKS && $this->passengers !== []){
                $this->removePassengers();
            }
        }else{
            $this->underwaterTicks = 0;
        }

        if($changed){
            $this->broadcastMetadata();
        }

        if($this->getDriver() === null){
            $this->float();
            $this->updatePassengers();
        }

        if($this->underwaterTicks === 0 && count($this->passengers) < $this->getMaxPassengers()){
            $this->pickUpMobs();
        }
    }

    private function pickUpMobs() : void{
        $reach = self::WIDTH / 2 + self::PICKUP_MARGIN;

        foreach($this->world->getMobsInNearbyChunks($this->position, $reach + self::MAX_PASSENGER_WIDTH / 2) as $mob){
            $width = $mob->getWidth();
            $position = $mob->getPosition();
            $range = $reach + $width / 2;

            if($width > self::MAX_PASSENGER_WIDTH || abs($position->x - $this->position->x) >= $range || abs($position->z - $this->position->z) >= $range ||
                $position->y >= $this->position->y + self::HEIGHT || $position->y + $mob->getHeight() <= $this->position->y){
                continue;
            }

            if($this->addMobPassenger($mob) && count($this->passengers) === $this->getMaxPassengers()){
                return;
            }
        }
    }

    public function isUnderwater() : bool{
        $top = $this->position->y + self::HEIGHT + 0.001;
        $half = self::WIDTH / 2;

        for($x = (int) floor($this->position->x - $half); $x <= (int) floor($this->position->x + $half); ++$x){
            for($z = (int) floor($this->position->z - $half); $z <= (int) floor($this->position->z + $half); ++$z){
                $water = $this->waterTop($x, (int) floor($top), $z);

                if($water !== null && $water > $top){
                    return true;
                }
            }
        }

        return false;
    }

    private function float() : void{
        $waterLevel = $this->getWaterLevel();
        $motion = $this->motion;

        if($waterLevel !== null && $this->isUnderwater()){
            $motion = new Vector3($motion->x * 0.45, $motion->y * 0.9 + 0.01, $motion->z * 0.45);
        }else{
            $friction = $waterLevel === null && $this->onGround ? $this->getGroundFriction() : 0.9;
            $motion = new Vector3($motion->x * $friction, $motion->y - self::GRAVITY, $motion->z * $friction);

            if($waterLevel !== null && $waterLevel > $this->position->y){
                $lift = ($waterLevel - $this->position->y) / self::HEIGHT;
                $motion = new Vector3($motion->x, ($motion->y + $lift * 0.06153846) * 0.75, $motion->z);
            }
        }

        $this->motion = new Vector3(abs($motion->x) < 0.003 ? 0.0 : $motion->x, $motion->y, abs($motion->z) < 0.003 ? 0.0 : $motion->z);
        $this->step();
    }

    private function step() : void{
        $steps = (int) max(1, ceil($this->motion->length() / self::STEP));
        [$x, $y, $z] = [$this->position->x, $this->position->y, $this->position->z];
        [$dx, $dy, $dz] = [$this->motion->x / $steps, $this->motion->y / $steps, $this->motion->z / $steps];
        $ground = false;

        for($i = 0; $i < $steps; ++$i){
            if($dy !== 0.0){
                if(self::boxBlocked($this->world, $x, $y + $dy, $z)){
                    $ground = $ground || $dy < 0;
                    $y = $dy < 0 ? floor($y + $dy) + 1.0 : floor($y + $dy + self::HEIGHT) - self::HEIGHT;

                    if(self::boxBlocked($this->world, $x, $y, $z)){
                        $y = $this->position->y;
                    }

                    $dy = 0.0;
                }else{
                    $y += $dy;
                }
            }

            if($dx !== 0.0){
                if(self::boxBlocked($this->world, $x + $dx, $y, $z)){
                    $dx = 0.0;
                }else{
                    $x += $dx;
                }
            }

            if($dz !== 0.0){
                if(self::boxBlocked($this->world, $x, $y, $z + $dz)){
                    $dz = 0.0;
                }else{
                    $z += $dz;
                }
            }
        }

        $this->onGround = $ground;
        $this->motion = new Vector3($dx === 0.0 ? 0.0 : $this->motion->x, $dy === 0.0 ? 0.0 : $this->motion->y, $dz === 0.0 ? 0.0 : $this->motion->z);
        $this->move(new Vector3($x, $y, $z), $this->yaw, 0.0);
    }

    private function getWaterLevel() : ?float{
        $level = null;
        $half = self::WIDTH / 2;
        $bottom = $this->position->y;
        $y = (int) floor($bottom);

        for($x = (int) floor($this->position->x - $half); $x <= (int) floor($this->position->x + $half); ++$x){
            for($z = (int) floor($this->position->z - $half); $z <= (int) floor($this->position->z + $half); ++$z){
                for($by = $y; $by <= (int) floor($bottom + self::HEIGHT); ++$by){
                    $top = $this->waterTop($x, $by, $z);

                    if($top !== null && $top > $bottom){
                        $level = max($level ?? $top, $top);
                    }
                }
            }
        }

        return $level;
    }

    private function isInLava() : bool{
        $half = self::WIDTH / 2;

        for($x = (int) floor($this->position->x - $half); $x <= (int) floor($this->position->x + $half); ++$x){
            for($z = (int) floor($this->position->z - $half); $z <= (int) floor($this->position->z + $half); ++$z){
                $name = $this->world->getBlock($x, (int) floor($this->position->y + 0.1), $z)->getName();

                if($name === BlockIds::LAVA || $name === BlockIds::FLOWING_LAVA){
                    return true;
                }
            }
        }

        return false;
    }

    private function waterTop(int $x, int $y, int $z) : ?float{
        if($y < Chunk::MIN_Y || $y > Chunk::MAX_Y || !$this->world->isChunkLoaded($x >> 4, $z >> 4)){
            return null;
        }

        $block = $this->world->getBlock($x, $y, $z);

        if($block->getName() !== BlockIds::WATER && $block->getName() !== BlockIds::FLOWING_WATER){
            return null;
        }

        $above = $this->world->getBlock($x, $y + 1, $z)->getName();

        if($above === BlockIds::WATER || $above === BlockIds::FLOWING_WATER){
            return $y + 1.0;
        }

        $depth = $block->hasProperty(BlockProperties::LIQUID_DEPTH) ? (int) $block->getProperty(BlockProperties::LIQUID_DEPTH) : 0;
        return $y + ($depth >= 8 ? 8 : 8 - $depth) / 9;
    }

    private function getGroundFriction() : float{
        $name = $this->world->getBlock($this->position->getFloorX(), (int) floor($this->position->y - 0.01), $this->position->getFloorZ())->getName();

        return match($name){
            BlockIds::ICE, BlockIds::PACKED_ICE, BlockIds::FROSTED_ICE => 0.98,
            BlockIds::BLUE_ICE => 0.989,
            BlockIds::SLIME => 0.8,
            default => 0.6
        };
    }

    private static function boxBlocked(World $world, float $x, float $y, float $z) : bool{
        $half = self::WIDTH / 2;

        for($bx = (int) floor($x - $half); $bx <= (int) floor($x + $half - 0.0001); ++$bx){
            for($by = (int) floor($y); $by <= (int) floor($y + self::HEIGHT - 0.0001); ++$by){
                for($bz = (int) floor($z - $half); $bz <= (int) floor($z + $half - 0.0001); ++$bz){
                    if($by < Chunk::MIN_Y || !$world->isChunkLoaded($bx >> 4, $bz >> 4) || BlockCollision::isSolid($world->getBlock($bx, $by, $bz))){
                        return true;
                    }
                }
            }
        }

        return false;
    }
}