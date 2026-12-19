<?php

declare(strict_types=1);

namespace raspberry\entity;

use raspberry\block\BlockIds;
use raspberry\block\BigDripleaf;
use raspberry\block\BlockCollision;
use raspberry\block\BlockProperties;
use raspberry\block\growth\Farmland;

use raspberry\entity\ai\Behavior;
use raspberry\entity\effect\Effect;
use raspberry\entity\effect\EffectInstance;
use raspberry\entity\damage\DamageSource;
use raspberry\entity\monster\Creeper;
use raspberry\entity\monster\Monster;
use raspberry\entity\object\ExperienceOrb;
use raspberry\entity\object\LeashKnot;

use raspberry\item\enchantment\Enchantment;
use raspberry\item\Item;
use raspberry\item\ItemIds;
use raspberry\item\ItemSerializer;

use raspberry\math\Vector3;

use raspberry\nbt\NbtException;
use raspberry\nbt\tag\CompoundTag;

use raspberry\network\mcpe\protocol\ActorEventPacket;
use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\MobEffectPacket;
use raspberry\network\mcpe\protocol\SetActorDataPacket;
use raspberry\network\mcpe\protocol\types\EntityMetadata;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use raspberry\player\Achievements;
use raspberry\player\Player;

use raspberry\world\Chunk;
use raspberry\world\GameRules;
use raspberry\world\World;
use raspberry\world\spawn\SpawnRules;

use raspberry\event\entity\EntityDeathEvent;

use JsonException;

use function array_map;
use function atan2;
use function ceil;
use function crc32;
use function floor;
use function hypot;
use function is_finite;
use function max;
use function min;
use function mt_getrandmax;
use function mt_rand;
use function rad2deg;
use function round;

abstract class Mob extends Living{

    /** how far away a player can still feed, shear or milk a mob */
    public const float INTERACT_REACH = 6.0;

    /** what the native side reports about where a mob is */
    public const int STATE_ON_GROUND = 1;
    public const int STATE_IN_WATER = 2;
    public const int STATE_HEAD_IN_WATER = 4;
    public const int STATE_IN_LAVA = 8;
    public const int STATE_HAZARD = 16;
    public const int STATE_IN_FIRE = 32;
    public const int STATE_CLIMBING = 64;

    /** flags the native side takes */
    public const int AI_BABY = 1;
    public const int AI_IN_LOVE = 2;
    public const int AI_SLOW_FALL = 4;
    public const int AI_DISABLED = 8;
    public const int AI_ON_FIRE = 16;
    public const int AI_AVOID_WATER = 32;
    public const int AI_BRIGHT = 64;
    public const int AI_CLIMBER = 128;
    public const int AI_AQUATIC = 256;
    public const int AI_DAYTIME = 512;
    public const int AI_CALM = 1024;
    public const int AI_JUMPER = 2048;
    public const int AI_MONSTER = 4096;
    public const int AI_FLYING = 8192;
    public const int AI_LADDER_CLIMBER = 16384;
    public const int AI_STATIONARY = 32768;
    public const int AI_LOOK_AT_PLAYERS = 65536;

    public const int EVENT_FALL = 1;
    public const int EVENT_EAT_START = 2;
    public const int EVENT_EAT_BLOCK = 3;
    public const int EVENT_BRED = 4;
    public const int EVENT_LAND = 5;
    public const int EVENT_ATTACK = 6;
    public const int EVENT_TARGET = 7;
    public const int EVENT_SWELL = 8;
    public const int EVENT_USE_ITEM = 9;
    public const int EVENT_SHOOT = 10;

    public const float BABY_SCALE = 0.5;

    private const int VIEWER_UPDATE_TICKS = 20;

    /** how long a dead mob lies there before it goes up in smoke */
    private const int DEATH_TICKS = 20;

    /** a kill counts as a player's for this long after their last hit */
    private const int PLAYER_KILL_TICKS = 100;

    private const float SAFE_FALL = 3.0;
    private const float MELEE_SPRINT_BOOST = 0.4;
    private const float MELEE_ENCHANTMENT_BOOST = 0.46;
    private const float MELEE_BOOST_VERTICAL_FACTOR = 0.3;
    private const float MELEE_FALLBACK_AIR_LIFT = 0.285;

    private const float LEASH_DISMOUNT_DISTANCE_SQUARED = 49.0;

    private const float LEASH_BREAK_DISTANCE_SQUARED = 144.0;

    protected float $headYaw;

    protected int $state = 0;

    protected bool $baby = false;

    protected ?Item $headItem = null;

    protected int $ticksLived = 0;

    protected int $deathTicks = 0;

    protected ?Player $lastPlayerAttacker = null;

    protected int $lastPlayerHit = 0;

    /** what the mob goes after, chosen by its target behaviors */
    protected ?Living $target = null;

    private string $nameTag = "";

    private bool $nameTagVisible = true;

    private bool $stationary = false;

    private bool $lookAtPlayers = false;

    private bool $invulnerable = false;

    private int $ambientDelay;

    private ?Vector3 $lastSurroundingsPosition = null;

    private ?Vehicle $vehicle = null;

    private Player|LeashKnot|null $leashHolder = null;

    private bool $paidLead = false;

    /** @var list<Item>|null */
    private ?array $registeredDrops = null;

    private ?int $registeredXp = null;

    public function __construct(World $world, Vector3 $position, float $yaw = 0.0){
        parent::__construct($world, $position);

        $this->yaw = $yaw;
        $this->headYaw = $yaw;
        $this->maxHealth = $this->getDefaultMaxHealth();
        $this->health = $this->maxHealth;
        $this->movementSpeed = $this->getDefaultMovementSpeed();
        $this->ambientDelay = $this->nextAmbientDelay();

        $world->getMobEngine()->add($this);
    }

    /** an EntityIds constant */
    abstract public function getNetworkTypeId() : string;

    abstract protected function getBaseWidth() : float;

    abstract protected function getBaseHeight() : float;

    abstract protected function getDefaultMaxHealth() : float;

    abstract protected function getDefaultMovementSpeed() : float;

    /**
     * @return list<Behavior>
     */
    abstract public function getBehaviors() : array;

    /**
     * @return list<Item>
     */
    abstract protected function getDrops(int $looting) : array;

    public function getXpReward() : int{
        return 0;
    }

    /**
     * @internal
     * @param list<Item>|null $drops
     */
    public function setRegisteredDeathRewards(?array $drops, ?int $xp) : void{
        $this->registeredDrops = $drops;
        $this->registeredXp = $xp;
    }

    protected function getAiFlags() : int{
        return 0;
    }

    public function getEngineFlags() : int{
        return $this->getAiFlags() | ($this->baby ? self::AI_BABY : 0) | ($this->isOnFire() ? self::AI_ON_FIRE : 0) |
            (SpawnRules::canClimbLadders($this->getNetworkTypeId()) ? self::AI_LADDER_CLIMBER : 0) |
            ($this->stationary ? self::AI_STATIONARY : 0) | ($this->lookAtPlayers ? self::AI_LOOK_AT_PLAYERS : 0);
    }

    public function getKind() : int{
        return crc32($this->getNetworkTypeId());
    }

    public function getScale() : float{
        return $this->baby ? self::BABY_SCALE : 1.0;
    }

    public function getWidth() : float{
        return $this->getBaseWidth() * $this->getScale();
    }

    public function getHeight() : float{
        return $this->getBaseHeight() * $this->getScale();
    }

    public function getEyeHeight() : float{
        return $this->getHeight() * 0.85;
    }

    public function getNetworkOffset() : float{
        return 0.0;
    }

    public function getHeadYaw() : float{
        return $this->headYaw;
    }

    public function isBaby() : bool{
        return $this->baby;
    }

    public function setBaby(bool $baby) : void{
        if($this->baby !== $baby){
            $this->baby = $baby;
            $this->world->getMobEngine()->update($this);
            $this->sendMetadata();
        }
    }

    public function isOnGround() : bool{
        return ($this->state & self::STATE_ON_GROUND) !== 0;
    }

    public function getTarget() : ?Living{
        return $this->target !== null && $this->target->isAlive() && !$this->target->isClosed() ? $this->target : null;
    }

    public function isInWater() : bool{
        return ($this->state & self::STATE_IN_WATER) !== 0;
    }

    public function isHeadInWater() : bool{
        return ($this->state & self::STATE_HEAD_IN_WATER) !== 0;
    }

    public function getVehicle() : ?Vehicle{
        return $this->vehicle;
    }

    public function getNameTag() : string{
        return $this->nameTag;
    }

    public function isNameTagVisible() : bool{
        return $this->nameTag !== "" && $this->nameTagVisible;
    }

    public function setNameTag(string $name, bool $visible = true) : void{
        $visible = $name === "" || $visible;

        if($this->nameTag !== $name || $this->nameTagVisible !== $visible){
            $this->nameTag = $name;
            $this->nameTagVisible = $visible;
            $this->sendMetadata();
        }
    }

    public function isStationary() : bool{
        return $this->stationary;
    }

    /**
     * Keeps the mob at its position while allowing rotation and player interaction.
     */
    public function setStationary(bool $stationary = true) : void{
        if($this->stationary === $stationary){
            return;
        }

        $this->stationary = $stationary;
        $this->target = null;
        parent::setMotion(new Vector3(0, 0, 0));

        if($stationary){
            $this->vehicle?->removeMobPassenger($this, true);
        }

        $engine = $this->world->getMobEngine();
        $engine->update($this);
        $engine->teleport($this);
        $this->sendMetadata();
    }

    public function isLookingAtPlayers() : bool{
        return $this->lookAtPlayers;
    }

    /**
     * Lets a stationary mob turn toward the closest player within eight blocks.
     */
    public function setLookAtPlayers(bool $enabled = true) : void{
        $this->lookAtPlayers = $enabled;
        $this->world->getMobEngine()->update($this);
    }

    public function lookAt(Vector3 $point) : void{
        $eyes = $this->getEyePosition();
        [$dx, $dy, $dz] = [$point->x - $eyes->x, $point->y - $eyes->y, $point->z - $eyes->z];

        if(!is_finite($dx) || !is_finite($dy) || !is_finite($dz) || ($dx == 0.0 && $dy == 0.0 && $dz == 0.0)){
            return;
        }

        $yaw = $dx == 0.0 && $dz == 0.0 ? $this->yaw : rad2deg(atan2(-$dx, $dz));
        $pitch = -rad2deg(atan2($dy, hypot($dx, $dz)));
        $previousHeadYaw = $this->headYaw;
        $this->headYaw = $yaw;

        if(!$this->move($this->position, $yaw, $pitch) && $previousHeadYaw !== $yaw){
            foreach($this->viewers as $viewer){
                $viewer->getNetworkSession()->moveEntity($this);
            }
        }
    }

    public function isInvulnerable() : bool{
        return $this->invulnerable;
    }

    public function setInvulnerable(bool $invulnerable = true) : void{
        $this->invulnerable = $invulnerable;
    }

    public function getLeashHolder() : Player|LeashKnot|null{
        return $this->leashHolder;
    }

    public function canLeashTo(Vector3 $position) : bool{
        return $this->position->distanceSquared($position) <= self::LEASH_BREAK_DISTANCE_SQUARED;
    }

    public function hasTautLeash() : bool{
        return $this->leashHolder !== null && $this->leashHolder->getPosition()->distanceSquared($this->position) > self::LEASH_DISMOUNT_DISTANCE_SQUARED;
    }

    public function getLeashInteractText(Player $player) : ?string{
        $held = $player->getInventory()->getItemInHand()->getId();

        if($this->leashHolder !== null){
            return $this->leashHolder === $player || $held === ItemIds::SHEARS ? "action.interact.unleash" : null;
        }

        return $held === ItemIds::LEAD && match($this->getNetworkTypeId()){
            EntityIds::CHICKEN, EntityIds::COW, EntityIds::MOOSHROOM, EntityIds::PIG, EntityIds::SHEEP, EntityIds::SNOW_GOLEM => true,
            default => false
        } ? "action.interact.leash" : null;
    }

    /** @internal */
    public function onLeashInteract(Player $player) : bool{
        if($this->closed || !$this->isAlive() || $player->getWorld() !== $this->world || $this->getLeashInteractText($player) === null){
            return false;
        }

        if($this->leashHolder !== null){
            if($player->getInventory()->getItemInHand()->getId() === ItemIds::SHEARS){
                $player->wearHeld(1);
            }

            $this->releaseLeash();
            return true;
        }

        $this->paidLead = !$player->getGameMode()->hasInstantBuild();
        self::useUpHeld($player);
        $this->setLeashHolder($player);
        $this->playSound(LevelSoundEvent::LEAD_LEASH);
        return true;
    }

    /** @internal */
    public function setLeashHolder(Player|LeashKnot $holder) : void{
        $previous = $this->leashHolder;
        $this->leashHolder = $holder;

        if($previous instanceof LeashKnot && $previous !== $holder){
            $previous->removeMob($this);
        }

        if($holder instanceof LeashKnot){
            $holder->addMob($this);
        }

        $this->world->getMobEngine()->updateLeash($this);
        $this->sendMetadata();
    }

    /** @internal */
    public function releaseLeash(bool $drop = true, bool $snapped = false) : void{
        if($this->leashHolder === null){
            return;
        }

        $holder = $this->leashHolder;
        $paid = $this->paidLead;
        $this->leashHolder = null;
        $this->paidLead = false;

        if($holder instanceof LeashKnot){
            $holder->removeMob($this);
        }

        $this->world->getMobEngine()->updateLeash($this);

        if($drop){
            $this->sendMetadata();
            $this->playSound($snapped ? LevelSoundEvent::LEAD_BREAK : LevelSoundEvent::LEAD_UNLEASH);

            if($paid){
                $this->world->dropItem($this->position, new Item(ItemIds::LEAD));
            }
        }
    }

    /** @internal */
    public function setVehicle(?Vehicle $vehicle) : void{
        $this->vehicle = $vehicle;
        $engine = $this->world->getMobEngine();

        if($vehicle !== null){
            $engine->remove($this);
            $this->state = 0;
            $this->target = null;
        }elseif(!$this->closed && $this->isAlive()){
            $engine->add($this);
        }

        if($vehicle === null){
            $this->sendMetadata();
        }
    }

    /**
     * @return array<string, string|int|float|bool>
     */
    public function getSyncedProperties() : array{
        return [];
    }

    public function createMetadata() : EntityMetadata{
        $metadata = new EntityMetadata();
        $metadata->setFlag(EntityMetadata::FLAG_HAS_GRAVITY, !$this->stationary);
        $metadata->setFlag(EntityMetadata::FLAG_HAS_COLLISION);
        $metadata->setFlag(EntityMetadata::FLAG_CAN_CLIMB);
        $metadata->setFlag(EntityMetadata::FLAG_ON_FIRE, $this->isOnFire());
        $metadata->setFlag(EntityMetadata::FLAG_BREATHING, $this->isBreathing());
        $metadata->setFlag(EntityMetadata::FLAG_BABY, $this->baby);
        $metadata->setFlag(EntityMetadata::FLAG_SHOW_NAME, $this->isNameTagVisible());
        $metadata->setString(EntityMetadata::KEY_NAME, $this->nameTag);

        if($this->stationary){
            $metadata->setFlag(EntityMetadata::FLAG_ALWAYS_SHOW_NAME, $this->isNameTagVisible());
        }

        $metadata->setByte(EntityMetadata::KEY_ALWAYS_SHOW_NAME_TAG, $this->stationary && $this->isNameTagVisible() ? 1 : 0);
        $metadata->setFlag(EntityMetadata::FLAG_LEASHED, $this->leashHolder !== null);
        $metadata->setLong(EntityMetadata::KEY_LEASH_HOLDER, $this->leashHolder?->getId() ?? -1);
        $metadata->setLong(EntityMetadata::KEY_FLAGS_TWO, 0);
        $metadata->setFloat(EntityMetadata::KEY_SCALE, $this->getScale());
        $metadata->setFloat(EntityMetadata::KEY_WIDTH, $this->getWidth());
        $metadata->setFloat(EntityMetadata::KEY_HEIGHT, $this->getHeight());
        $metadata->setShort(EntityMetadata::KEY_AIR_SUPPLY, $this->getAir());
        $metadata->setShort(EntityMetadata::KEY_AIR_SUPPLY_MAX, self::MAX_AIR);
        $metadata->setInt(EntityMetadata::KEY_VARIANT, 0);
        $metadata->setByte(EntityMetadata::KEY_COLOR_INDEX, 0);
        $lock = $this->vehicle?->getRiderRotationLock();
        $metadata->setByte(EntityMetadata::KEY_RIDER_ROTATION_LOCKED, $lock === null ? 0 : 1);

        if($this->vehicle !== null){
            $seat = $this->vehicle->getMobSeat($this);
            $metadata->setVector3(EntityMetadata::KEY_RIDER_SEAT_POSITION, $seat->x, $seat->y, $seat->z);
            if($lock !== null){
                $metadata->setFloat(EntityMetadata::KEY_RIDER_MAX_ROTATION, $lock);
                $metadata->setFloat(EntityMetadata::KEY_RIDER_MIN_ROTATION, 1.0);
            }

            $metadata->setFloat(EntityMetadata::KEY_RIDER_SEAT_ROTATION_OFFSET, $this->vehicle->getMobSeatRotationOffset($this));
        }

        $this->effects->writeMetadata($metadata);
        return $metadata;
    }

    public function sendMetadata() : void{
        if($this->viewers === []){
            return;
        }

        $packet = SetActorDataPacket::create($this->id, $this->createMetadata(), $this->world->getCurrentTick());

        foreach($this->viewers as $viewer){
            $viewer->getNetworkSession()->sendDataPacket($packet);
        }
    }

    protected function broadcastEvent(int $event, int $data = 0) : void{
        foreach($this->viewers as $viewer){
            $viewer->getNetworkSession()->sendActorEvent($this, $event, $data);
        }
    }

    /**
     * Plays one of this mob's own sounds (a LevelSoundEvent constant) to the players nearby.
     */
    public function playSound(string $sound) : void{
        $packet = LevelSoundEventPacket::create($sound, $this->position->x, $this->position->y, $this->position->z);
        $packet->entityType = $this->getNetworkTypeId();
        $packet->babyMob = $this->baby;
        $this->world->broadcastPacket($this->position->getFloorX(), $this->position->getFloorZ(), $packet);
    }

    protected function nextAmbientDelay() : int{
        return 160 + mt_rand(0, 320);
    }

    /**
     * @throws JsonException
     */
    public function tick(int $currentTick) : void{
        if($this->closed){
            return;
        }

        if(!$this->isAlive()){
            if(++$this->deathTicks >= self::DEATH_TICKS){
                $this->broadcastEvent(ActorEventPacket::DEATH_SMOKE_CLOUD);
                $this->close();
            }

            return;
        }

        parent::tick($currentTick);

        if($this->isAlive()){
            $this->effects->tick();
        }

        if($this->ticksLived++ % self::VIEWER_UPDATE_TICKS === 0){
            $this->updateViewers();
        }

        if($this->leashHolder !== null){
            $holder = $this->leashHolder;
            $distance = $holder->getPosition()->distanceSquared($this->position);

            if($holder->isClosed() || $holder->getWorld() !== $this->world || $distance > self::LEASH_BREAK_DISTANCE_SQUARED ||
                ($holder instanceof Player && (!$holder->isOnline() || $holder->isDead() || !$holder->getGameMode()->allowsInteraction()))){
                $this->releaseLeash(true, true);
            }elseif($distance > self::LEASH_DISMOUNT_DISTANCE_SQUARED){
                $this->vehicle?->removeMobPassenger($this, true);
            }
        }

        $this->tickSurroundings();

        if($this->isAlive() && --$this->ambientDelay <= 0){
            $this->ambientDelay = $this->nextAmbientDelay();
            $this->playSound(LevelSoundEvent::AMBIENT);
        }
    }

    /**
     * Lava, fire, cactus and the like, and being stuck in a block.
     *
     * @throws JsonException
     */
    protected function tickSurroundings() : void{
        if(($this->state & self::STATE_IN_LAVA) !== 0){
            $this->setOnFire(15);
            $this->damage(new DamageSource(DamageSource::CAUSE_LAVA, 4.0));
        }

        if(($this->state & self::STATE_IN_FIRE) !== 0){
            $this->setOnFire(8);
            $this->damage(new DamageSource(DamageSource::CAUSE_FIRE, 1.0));
        }

        if($this->isOnGround()){
            BigDripleaf::onStandingAt($this->world, $this->position);
        }

        $moved = $this->lastSurroundingsPosition === null || $this->lastSurroundingsPosition->x !== $this->position->x || $this->lastSurroundingsPosition->z !== $this->position->z;
        $this->lastSurroundingsPosition = $this->position;

        if(($this->state & self::STATE_HAZARD) !== 0){
            $hazard = $this->getHazardDamage($moved);

            if($hazard !== null){
                $this->damage($hazard);
            }
        }

        if($this->ticksLived % 10 === 0){
            $eye = $this->getEyePosition();

            if($this->world->isChunkLoaded($eye->getChunkX(), $eye->getChunkZ()) && BlockCollision::isFullCube($this->world->getBlock($eye->getFloorX(), $eye->getFloorY(), $eye->getFloorZ()))){
                $this->damage(new DamageSource(DamageSource::CAUSE_SUFFOCATION, 1.0));
            }
        }
    }

    private function getHazardDamage(bool $moved) : ?DamageSource{
        $x = $this->position->getFloorX();
        $y = (int) floor($this->position->y + 0.05);
        $z = $this->position->getFloorZ();

        if($y < Chunk::MIN_Y || $y > Chunk::MAX_Y || !$this->world->isChunkLoaded($x >> 4, $z >> 4)){
            return null;
        }

        $block = $this->world->getBlock($x, $y, $z);

        if($block->getName() !== BlockIds::SWEET_BERRY_BUSH){
            return new DamageSource(DamageSource::CAUSE_CONTACT, 1.0);
        }

        $type = $this->getNetworkTypeId();

        if(!$moved || $block->getProperty(BlockProperties::GROWTH) === 0 || $type === EntityIds::FOX || $type === EntityIds::BEE){
            return null;
        }

        return new DamageSource(DamageSource::CAUSE_SWEET_BERRY, 1.0);
    }

    /**
     * @internal
     */
    public function onEngineMove(float $x, float $y, float $z, float $yaw, float $headYaw, float $pitch, int $state) : void{
        if($this->closed || !$this->isAlive()){
            return;
        }

        $this->state = $state;

        if(!$this->stationary){
            $this->position = new Vector3($x, $y, $z);
        }elseif(!$this->lookAtPlayers){
            return;
        }

        $this->yaw = $yaw;
        $this->headYaw = $headYaw;
        $this->pitch = $pitch;

        foreach($this->viewers as $viewer){
            $viewer->getNetworkSession()->moveEntity($this);
        }
    }

    /**
     * @internal
     */
    public function onEngineEvent(int $kind, float $value, int $x, int $y, int $z, int $other) : void{
        if($this->stationary){
            return;
        }

        if($kind === self::EVENT_TARGET){
            $target = $other === 0 ? null : $this->world->getEntity($other);
            $this->target = $target instanceof Living ? $target : null;
            return;
        }

        if($kind === self::EVENT_ATTACK){
            $target = $this->world->getEntity($other);

            if($target instanceof Living && $target->isAlive()){
                $this->broadcastEvent(ActorEventPacket::ARM_SWING);
                $this->onAttack($target);
            }

            return;
        }

        if($kind === self::EVENT_LAND){
            Farmland::trample($this->world, $x, $y, $z, $this, $value);
            return;
        }

        if($kind === self::EVENT_FALL && $this->takesFallDamage()){
            $damage = ceil($value - self::SAFE_FALL);

            if($damage > 0){
                $this->playSound($damage > 4 ? LevelSoundEvent::FALL_BIG : LevelSoundEvent::FALL_SMALL);
                $this->damage(new DamageSource(DamageSource::CAUSE_FALL, $damage));
            }
        }
    }

    protected function takesFallDamage() : bool{
        return true;
    }

    protected function onAttack(Living $target) : void{

    }

    /**
     * Spawned by natural spawning or a spawner, the way some mobs come out different.
     */
    public function onSpawnedNaturally() : void{

    }

    public function getHeldItem() : ?Item{
        return null;
    }

    public function getOffhandItem() : ?Item{
        return null;
    }

    public function getHeadItem() : ?Item{
        return $this->headItem === null ? null : clone $this->headItem;
    }

    public function setHeadItem(?Item $item) : void{
        $this->headItem = $item === null || $item->isNull() ? null : clone $item;

        foreach($this->viewers as $viewer){
            $viewer->getNetworkSession()->sendMobHeadItem($this);
        }
    }

    /**
     * @internal
     */
    public function applyMeleeKnockback(float $x, float $z, bool $sprinting, int $enchantmentLevel) : void{
        $length = hypot($x, $z);
        $scale = 1.0 - min(1.0, $this->getKnockbackResistance());

        if($this->stationary || $length < 0.0001 || $scale <= 0.0){
            return;
        }

        $boost = ($sprinting ? self::MELEE_SPRINT_BOOST : 0.0) + $enchantmentLevel * self::MELEE_ENCHANTMENT_BOOST;

        $force = self::KNOCKBACK;
        $lift = $this->isOnGround() ? self::KNOCKBACK : self::MELEE_FALLBACK_AIR_LIFT;

        if($boost > 0.0){
            $force = $force / 2 + $boost;
            $lift = min(self::KNOCKBACK, $lift / 2 + $boost * self::MELEE_BOOST_VERTICAL_FACTOR);
        }

        $unitX = $x / $length;
        $unitZ = $z / $length;

        if($this->world->getMobEngine()->queueMeleeKnockback($this, $unitX, $unitZ, $boost, $scale)){
            // Report the requested impulse immediately. The worker blends it with the mob's live velocity.
            $this->motion = new Vector3($unitX * $force * $scale, $lift * $scale, $unitZ * $force * $scale);
        }else{
            $this->knockBack($x, $z, $force, $lift);
        }
    }

    public function setMotion(Vector3 $motion) : void{
        if($this->stationary){
            return;
        }

        parent::setMotion($motion);
        $this->world->getMobEngine()->setMotion($this, $motion);
    }

    protected function doTeleport(Vector3 $position, ?float $yaw, ?float $pitch, ?World $world) : void{
        $this->vehicle?->removeMobPassenger($this, true);
        $moving = $world !== null && $world !== $this->world;

        if($moving){
            $this->releaseLeash();
            $this->world->getMobEngine()->remove($this);
        }

        parent::doTeleport($position, $yaw, $pitch, $world);
        $this->headYaw = $this->yaw;

        if($moving){
            $this->world->getMobEngine()->add($this);
        }else{
            $this->world->getMobEngine()->teleport($this);
        }
    }

    protected function onFireChanged() : void{
        $this->world->getMobEngine()->update($this);
        $this->sendMetadata();
    }

    protected function onAirChanged() : void{

    }

    protected function onAttributesChanged() : void{
        $this->world->getMobEngine()->update($this);
    }

    public function onEffectAdded(EffectInstance $effect, ?EffectInstance $old) : void{
        parent::onEffectAdded($effect, $old);
        $this->sendEffect($old === null ? MobEffectPacket::EVENT_ADD : MobEffectPacket::EVENT_UPDATE, $effect);
    }

    public function onEffectRemoved(EffectInstance $effect) : void{
        parent::onEffectRemoved($effect);
        $this->sendEffect(MobEffectPacket::EVENT_REMOVE, $effect);
    }

    private function sendEffect(int $event, EffectInstance $effect) : void{
        if($this->viewers === []){
            return;
        }

        $active = $event !== MobEffectPacket::EVENT_REMOVE;
        $packet = MobEffectPacket::create($this->id, $event, $effect->getEffect()->value, $active ? $effect->getAmplifier() : 0,
            $active && $effect->isVisible(), $active ? $effect->getDuration() : 0, $active && $effect->isAmbient(), 0);

        foreach($this->viewers as $viewer){
            $viewer->getNetworkSession()->sendDataPacket($packet);
        }

        $this->sendMetadata();
    }

    protected function updateEffectAttributes() : void{
        $speed = $this->getDefaultMovementSpeed() * (1.0 + 0.2 * $this->effects->getLevel(Effect::SPEED)) * max(0.0, 1.0 - 0.15 * $this->effects->getLevel(Effect::SLOWNESS));
        $maxHealth = $this->getDefaultMaxHealth() + 4.0 * $this->effects->getLevel(Effect::HEALTH_BOOST);

        if($speed !== $this->movementSpeed || $maxHealth !== $this->maxHealth){
            $this->movementSpeed = $speed;
            $this->setMaxHealth($maxHealth);
        }
    }

    protected function onDamaged(DamageSource $source) : void{
        $attacker = $source->getAttacker();

        if($attacker instanceof Player){
            $this->lastPlayerAttacker = $attacker;
            $this->lastPlayerHit = $this->ticksLived;
        }

        $this->broadcastEvent(ActorEventPacket::HURT);
        $this->world->getMobEngine()->hurt($this, $attacker);
    }

    /**
     * The player whose kill this is, when they hit the mob in its last seconds.
     */
    protected function getKiller() : ?Player{
        $player = $this->lastPlayerAttacker;
        return $player !== null && $player->isOnline() && $this->ticksLived - $this->lastPlayerHit <= self::PLAYER_KILL_TICKS ? $player : null;
    }

    protected function onDeath() : void{
        $this->releaseLeash();
        $this->vehicle?->removeMobPassenger($this, true);
        $this->broadcastEvent(ActorEventPacket::DEATH);
        $this->world->getMobEngine()->remove($this);

        if($this->baby && !$this->dropsLootAsBaby()){
            return;
        }

        $killer = $this->getKiller();

        if($killer !== null && $this instanceof Monster){
            $killer->awardAchievement(Achievements::KILL_ENEMY);
        }

        $looting = $killer?->getInventory()->getItemInHand()->getEnchantmentLevel(Enchantment::LOOTING) ?? 0;

        $loot = $this->world->getGameRules()->getBool(GameRules::DO_MOB_LOOT);
        $drops = [];

        if($loot){
            $drops = $this->registeredDrops === null ? $this->getDrops($looting) :
                array_map(static fn(Item $item) : Item => clone $item, $this->registeredDrops);
        }

        if($loot && $this->lastDamageSource?->getCause() === DamageSource::CAUSE_ENTITY_EXPLOSION){
            $source = $this->lastDamageSource->getAttacker();

            if($source instanceof Creeper && $source->isPowered()){
                $head = match($this->getNetworkTypeId()){
                    EntityIds::ZOMBIE => ItemIds::ZOMBIE_HEAD,
                    EntityIds::SKELETON => ItemIds::SKELETON_SKULL,
                    EntityIds::CREEPER => ItemIds::CREEPER_HEAD,
                    default => null
                };

                if($head !== null){
                    $drops[] = new Item($head);
                }
            }
        }

        $event = new EntityDeathEvent($this, $drops, $loot && $killer !== null ? ($this->registeredXp ?? $this->getXpReward()) : 0, $killer);
        $event->call();

        foreach($event->getDrops() as $item){
            $this->world->dropItem($this->position, $item);
        }

        ExperienceOrb::award($this->world, $this->position, $event->getXp());
    }

    protected function dropsLootAsBaby() : bool{
        return false;
    }

    /**
     * How many of an item to drop: between $min and $max, and up to one more per level of looting.
     */
    protected static function lootCount(int $min, int $max, int $looting = 0) : int{
        $count = mt_rand($min, $max);
        return $looting > 0 ? $count + (int) round($looting * mt_rand() / mt_getrandmax()) : $count;
    }

    /**
     * A player used the item they hold on the mob. True when that did something.
     */
    public function onInteract(Player $player) : bool{
        $name = self::getHeldNameTag($player);

        if($name === null){
            return false;
        }

        $this->setNameTag($name);
        self::useUpHeld($player);
        return true;
    }

    /**
     * What the button says on touch screens while $player looks at the mob, "" for no button.
     */
    public function getInteractText(Player $player) : string{
        return self::getHeldNameTag($player) !== null ? "action.interact.name" : "";
    }

    private static function getHeldNameTag(Player $player) : ?string{
        $held = $player->getInventory()->getItemInHand();
        return $held->getId() === ItemIds::NAME_TAG ? $held->getCustomName() : null;
    }

    /**
     * Takes one of the item the player holds, outside creative.
     */
    protected static function useUpHeld(Player $player) : void{
        if($player->getGameMode()->hasInstantBuild()){
            return;
        }

        $held = $player->getInventory()->getItemInHand();
        $player->getInventory()->setItemInHand($held->getCount() > 1 ? $held->setCount($held->getCount() - 1) : Item::air());
    }

    /**
     * Gives the player an item, it drops at their feet when there is no room.
     */
    protected static function give(Player $player, Item $item) : void{
        foreach($player->getInventory()->addItem($item) as $left){
            $player->getWorld()->dropItem($player->getPosition(), $left);
        }
    }

    /**
     * What goes into the world's save for this mob, null for one that is not kept.
     */
    public function save() : ?CompoundTag{
        if(!$this->isAlive()){
            return null;
        }

        $tag = new CompoundTag();
        $tag->setString("identifier", $this->getNetworkTypeId());
        $tag->setDouble("X", $this->position->x);
        $tag->setDouble("Y", $this->position->y);
        $tag->setDouble("Z", $this->position->z);
        $tag->setFloat("Yaw", $this->yaw);
        $tag->setFloat("Health", $this->health);
        $tag->setShort("Fire", $this->fireTicks);
        $tag->setShort("Air", $this->air);
        $tag->setByte("IsBaby", $this->baby ? 1 : 0);

        if($this->stationary){
            $tag->setByte("Stationary", 1);
            $tag->setFloat("Pitch", $this->pitch);
        }

        if($this->lookAtPlayers){
            $tag->setByte("LookAtPlayers", 1);
        }

        if($this->invulnerable){
            $tag->setByte("Invulnerable", 1);
        }

        if($this->nameTag !== ""){
            $tag->setString("CustomName", $this->nameTag);
            $tag->setByte("ShowNameTag", $this->nameTagVisible ? 1 : 0);
        }

        if($this->paidLead){
            $tag->setByte("DropLead", 1);
        }

        if($this->leashHolder instanceof LeashKnot){
            [$x, $y, $z] = $this->leashHolder->getFence();
            $fence = new CompoundTag();
            $fence->setInt("X", $x);
            $fence->setInt("Y", $y);
            $fence->setInt("Z", $z);
            $tag->setTag("LeashFence", $fence);
        }

        if($this->headItem !== null){
            $tag->setTag("HeadItem", ItemSerializer::serialize($this->headItem));
        }

        return $tag;
    }

    /**
     * Takes over what save() wrote, the position aside: a loaded mob is made where it stood.
     */
    public function load(CompoundTag $tag) : void{
        $this->health = max(1.0, $tag->getFloat("Health", $this->maxHealth));
        $this->fireTicks = $tag->getShort("Fire", 0);
        $this->air = $tag->getShort("Air", self::MAX_AIR);
        $this->baby = $tag->getByte("IsBaby", 0) === 1;
        $this->stationary = $tag->getByte("Stationary", 0) === 1;
        $this->lookAtPlayers = $tag->getByte("LookAtPlayers", 0) === 1;
        $this->invulnerable = $tag->getByte("Invulnerable", 0) === 1;
        $this->pitch = $tag->getFloat("Pitch", 0.0);
        $this->nameTag = $tag->getString("CustomName", "") ?? "";
        $this->nameTagVisible = $tag->getByte("ShowNameTag", 1) === 1;

        $fence = $tag->getCompoundTag("LeashFence");
        [$x, $y, $z] = [$fence?->getInt("X"), $fence?->getInt("Y"), $fence?->getInt("Z")];
        $paidLead = $tag->getByte("DropLead", 0) === 1;

        if($x !== null && $y !== null && $z !== null && $this->canLeashTo(new Vector3($x + 0.5, $y + 0.5, $z + 0.5)) &&
            ($knot = LeashKnot::at($this->world, $x, $y, $z)) !== null){
            $this->paidLead = $paidLead;
            $this->setLeashHolder($knot);
        }elseif($paidLead){
            $this->world->dropItem($this->position, new Item(ItemIds::LEAD));
        }

        $head = $tag->getCompoundTag("HeadItem");

        try{
            $this->setHeadItem($head === null ? null : ItemSerializer::deserialize($head));
        }catch(NbtException){
            $this->setHeadItem(null);
        }
    }

    public function close() : void{
        if(!$this->closed){
            $this->releaseLeash();
            $this->vehicle?->removeMobPassenger($this, true);
            $this->world->getMobEngine()->remove($this);
        }

        parent::close();
    }
}