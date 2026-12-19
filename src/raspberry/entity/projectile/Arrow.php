<?php

declare(strict_types=1);

namespace raspberry\entity\projectile;

use raspberry\block\BlockIds;
use raspberry\block\BlockProperties;
use raspberry\block\Fire;
use raspberry\block\TNT;
use raspberry\block\growth\Nearby;

use raspberry\entity\Human;
use raspberry\entity\Living;
use raspberry\entity\EntityIds;
use raspberry\entity\damage\DamageSource;
use raspberry\entity\monster\Skeleton;

use raspberry\item\Item;
use raspberry\item\ItemIds;
use raspberry\item\Potion;

use raspberry\math\Vector3;

use raspberry\network\mcpe\protocol\ActorEventPacket;
use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\SetActorDataPacket;
use raspberry\network\mcpe\protocol\SetActorMotionPacket;
use raspberry\network\mcpe\protocol\TakeItemActorPacket;
use raspberry\network\mcpe\protocol\types\EntityMetadata;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use raspberry\player\GameMode;
use raspberry\player\Achievements;
use raspberry\player\Player;

use raspberry\world\GameRules;
use raspberry\world\World;
use raspberry\world\liquid\LiquidEngine;

use function ceil;
use function count;
use function intdiv;
use function max;
use function mt_rand;
use function mt_getrandmax;

class Arrow extends Projectile{

    public const int PICKUP_NONE = 0;
    public const int PICKUP_ANY = 1;
    public const int PICKUP_CREATIVE = 2;

    public const float BASE_DAMAGE = 2.0;

    /** an arrow stuck in a block goes after a minute */
    private const int GROUND_LIFE = 1200;

    private const int HIDDEN_LAUNCH_TICKS = 2;

    private const float NETWORK_SIZE = 0.25;

    /** a freshly stuck arrow cannot be picked up for this long */
    private const int SHAKE_TICKS = 7;

    private const int FIRE_SECONDS = 5;

    private const int CONTACT_FIRE_TICKS = 160;

    private float $baseDamage = self::BASE_DAMAGE;

    private bool $critical = false;

    private bool $crossbowShot = false;

    private int $piercing = 0;

    /** @var array<int, true> */
    private array $pierced = [];

    private int $punch = 0;

    /** Null keeps a Flame arrow burning until it is extinguished. */
    private ?int $fireTicks = 0;

    private int $pickup;

    /** the potion of a tipped arrow, null for a plain one */
    private ?int $potion = null;

    private int $groundTicks = 0;

    private int $shake = 0;

    public function __construct(World $world, Vector3 $position, Vector3 $motion, ?Living $owner, int $pickup = self::PICKUP_NONE, bool $spawn = true){
        $this->pickup = $pickup;

        parent::__construct($world, $position, $motion, $owner, $spawn);
    }

    public function getNetworkTypeId() : string{
        return EntityIds::ARROW;
    }

    public function getWidth() : float{
        return 0.5;
    }

    public function getHeight() : float{
        return 0.5;
    }

    protected function getGravity() : float{
        return 0.05;
    }

    protected function getDrag() : float{
        return $this->isInWater() ? 0.6 : 0.99;
    }

    public function getBaseDamage() : float{
        return $this->baseDamage;
    }

    public function setBaseDamage(float $damage) : void{
        $this->baseDamage = $damage;
    }

    public function isCritical() : bool{
        return $this->critical;
    }

    public function setCritical(bool $critical) : void{
        $this->critical = $critical;
    }

    public function setCrossbowShot(int $piercing) : void{
        $this->crossbowShot = true;
        $this->critical = true;
        $this->piercing = $piercing;
    }

    protected function hasPierced(Living $target) : bool{
        return isset($this->pierced[$target->getId()]);
    }

    public function setPunch(int $level) : void{
        $this->punch = $level;
    }

    public function setBurning(bool $burning) : void{
        $wasBurning = $this->fireTicks !== 0;
        $this->fireTicks = $burning ? null : 0;

        if($wasBurning !== $burning){
            $this->sendMetadata();
        }
    }

    public function setPotion(int $potion, bool $allowWater = false) : void{
        $this->potion = Potion::exists($potion) && ($potion > 0 || $allowWater) ? $potion : null;
    }

    public function isStuck() : bool{
        return $this->stuckIn !== null;
    }

    public function isOnGroundForMovement() : bool{
        return $this->isStuck();
    }

    public function createMetadata() : EntityMetadata{
        $metadata = parent::createMetadata();
        $stuck = $this->isStuck();
        $visible = $stuck || $this->age >= self::HIDDEN_LAUNCH_TICKS;
        $metadata->setFlag(EntityMetadata::FLAG_INVISIBLE, !$visible);
        $metadata->setFlag(EntityMetadata::FLAG_SHOW_NAME, $visible);
        $metadata->setFlag(EntityMetadata::FLAG_MOVING, $visible && !$stuck);
        $metadata->setFlag(EntityMetadata::FLAG_CRITICAL, $this->critical);
        $metadata->setFlag(EntityMetadata::FLAG_ON_FIRE, $this->fireTicks !== 0);
        $metadata->setFloat(EntityMetadata::KEY_WIDTH, self::NETWORK_SIZE);
        $metadata->setFloat(EntityMetadata::KEY_HEIGHT, self::NETWORK_SIZE);
        $metadata->setByte(EntityMetadata::KEY_CUSTOM_DISPLAY, $this->potion === null ? 0 : $this->potion + 1);
        return $metadata;
    }

    public function tick(int $currentTick) : void{
        if($this->closed){
            return;
        }

        $this->tickFire();

        if($this->stuckIn === null){
            parent::tick($currentTick);

            if($this->age === self::HIDDEN_LAUNCH_TICKS && !$this->closed && !$this->isStuck()){
                $this->sendMetadata();
            }

            return;
        }

        if(++$this->groundTicks >= self::GROUND_LIFE){
            $this->close();
            return;
        }

        [$x, $y, $z] = $this->stuckIn;

        if(!$this->isEmbeddedBlockPresent($x, $y, $z)){
            $this->stuckIn = null;
            $this->motion = new Vector3((mt_rand() / mt_getrandmax()) * 0.2, (mt_rand() / mt_getrandmax()) * 0.2, (mt_rand() / mt_getrandmax()) * 0.2);
            $this->sendMetadata();
            return;
        }

        if($this->shake > 0){
            --$this->shake;
            return;
        }

        $this->tryPickup();
    }

    private function tickFire() : void{
        [$x, $y, $z] = [$this->position->getFloorX(), $this->position->getFloorY(), $this->position->getFloorZ()];
        $block = Nearby::block($this->world, $x, $y, $z);

        if($block === null){
            return;
        }

        $wasBurning = $this->fireTicks !== 0;

        if($this->fireTicks !== null){
            if(Fire::isFire($block) || $block->getName() === BlockIds::LAVA || $block->getName() === BlockIds::FLOWING_LAVA){
                $this->fireTicks = self::CONTACT_FIRE_TICKS;
            }

            if($this->fireTicks > 0){
                --$this->fireTicks;
            }
        }

        if($this->fireTicks !== 0 && (LiquidEngine::isWater($block) ||
            LiquidEngine::isWater($this->world->getSecondaryBlock($x, $y, $z)) ||
            $this->world->isRainingAt($x, $y, $z) || $this->isStuckInWater())){
            $this->fireTicks = 0;
        }

        if($wasBurning !== ($this->fireTicks !== 0)){
            $this->sendMetadata();
        }
    }

    private function isStuckInWater() : bool{
        if($this->stuckIn === null){
            return false;
        }

        [$x, $y, $z] = $this->stuckIn;
        return $this->world->isChunkLoaded($x >> 4, $z >> 4) && LiquidEngine::isWater($this->world->getSecondaryBlock($x, $y, $z));
    }

    protected function onHitEntity(Living $target, Vector3 $point) : void{
        if($this->crossbowShot && $target instanceof Player && $this->owner instanceof Player && $target !== $this->owner &&
            !$this->owner->getNetworkSession()->getServer()->isPvpEnabled()){
            $this->close();
            return;
        }

        $speed = $this->motion->length();
        $damage = (int) ceil(max(0.0, $speed * $this->baseDamage));

        if($this->critical){
            $damage += mt_rand(0, intdiv($damage, 2) + 1);
        }

        if($this->fireTicks !== 0 && !$target instanceof Player){
            $target->setOnFire(self::FIRE_SECONDS);
        }

        $owner = $this->getOwner();
        $source = new DamageSource(DamageSource::CAUSE_PROJECTILE, (float) $damage, $owner ?? $this, bypassesShield: $this->piercing > 0);
        $landed = $target->damage($source);

        if($this->fireTicks !== 0 && $target instanceof Player && !$source->wasBlocked() && $target->isAlive()){
            $target->setOnFire(self::FIRE_SECONDS);
        }

        if(!$landed){
            $this->setMotion(new Vector3($this->motion->x * -0.1, $this->motion->y * -0.1, $this->motion->z * -0.1));
            return;
        }

        if($owner instanceof Player && $target instanceof Skeleton && !$target->isAlive() && $owner->getWorld() === $target->getWorld()){
            $from = $owner->getPosition();
            $to = $target->getPosition();
            $dx = $from->x - $to->x;
            $dz = $from->z - $to->z;

            if($dx * $dx + $dz * $dz >= 50 * 50){
                $owner->awardAchievement(Achievements::SNIPE_SKELETON);
            }
        }

        if($target->wasLastHitFresh()){
            $target->knockBack($this->motion->x, $this->motion->z);

            if($this->punch > 0){
                $target->knockBack($this->motion->x, $this->motion->z, $this->punch * 0.6, 0.1);
            }
        }

        if($this->potion !== null && $target->isAlive()){
            foreach(Potion::getEffects($this->potion, 8) as $effect){
                $target->getEffects()->add($effect);
            }
        }

        $this->playSound(LevelSoundEvent::BOW_HIT);

        if($this->piercing > 0){
            $this->pierced[$target->getId()] = true;

            if(count($this->pierced) <= $this->piercing){
                return;
            }
        }

        $this->close();
    }

    protected function onHitBlock(int $x, int $y, int $z, Vector3 $point) : void{
        $this->stuckIn = [$x, $y, $z];
        $this->shake = self::SHAKE_TICKS;
        $this->critical = false;
        $from = $this->position;
        $at = $point;

        if(!$this->world->getBlock($x, $y, $z)->hasProperty(BlockProperties::BUTTON_PRESSED_BIT)){
            $at = $from->getFloorX() === $x && $from->getFloorY() === $y && $from->getFloorZ() === $z
                ? $from
                : self::getEntryPoint($x, $y, $z, $point, $this->motion);
        }
        $this->move($at, $this->yaw, $this->pitch);
        $this->motion = new Vector3(0.0, 0.0, 0.0);

        if($this->fireTicks !== 0 && $this->isStuckInWater()){
            $this->fireTicks = 0;
        }

        $this->sendMetadata();
        $this->playSound(LevelSoundEvent::BOW_HIT);

        if($this->fireTicks !== 0 && $this->world->getGameRules()->getBool(GameRules::TNT_EXPLODES)){
            TNT::ignite($this->world, $x, $y, $z);
        }

        $packet = SetActorMotionPacket::create($this->id, 0.0, 0.0, 0.0, 0);
        $shake = ActorEventPacket::create($this->id, ActorEventPacket::SHAKE, $this->shake);

        foreach($this->viewers as $viewer){
            $session = $viewer->getNetworkSession();
            $session->sendDataPacket($packet);
            $session->sendDataPacket($shake);
        }
    }

    private function tryPickup() : void{
        if ($this->pickup === self::PICKUP_NONE) {
            return;
        }

        foreach ($this->world->getPlayers() as $player) {
            if (!$player->isSpawned() || $player->isDead() || $player->getGameMode() === GameMode::SPECTATOR) {
                continue;
            }

            $feet = $player->getPosition();
            $half = Human::WIDTH / 2 + 1;

            if ($this->position->x < $feet->x - $half || $this->position->x > $feet->x + $half || $this->position->z < $feet->z - $half || $this->position->z > $feet->z + $half ||
                $this->position->y < $feet->y - 0.5 || $this->position->y > $feet->y + Human::HEIGHT + 0.5) {
                continue;
            }

            if ($this->pickup === self::PICKUP_ANY && !$player->getGameMode()->hasInstantBuild()) {
                $arrow = new Item(ItemIds::ARROW, 1, $this->potion === null ? 0 : $this->potion + 1);

                if ($player->getInventory()->addItem($arrow) !== []) {
                    continue;
                }
            } elseif ($this->pickup === self::PICKUP_CREATIVE && !$player->getGameMode()->hasInstantBuild()) {
                continue;
            }

            $packet = TakeItemActorPacket::create($this->id, $player->getId());

            foreach ($this->viewers + [$player->getId() => $player] as $viewer) {
                $viewer->getNetworkSession()->sendDataPacket($packet);
            }

            $this->close();
            return;
        }
    }

    private function playSound(string $sound) : void{
        $packet = LevelSoundEventPacket::create($sound, $this->position->x, $this->position->y, $this->position->z);
        $packet->entityType = $this->getNetworkTypeId();
        $packet->entityUniqueId = $this->id;
        $this->world->broadcastPacket($this->position->getFloorX(), $this->position->getFloorZ(), $packet);
    }

    private function sendMetadata() : void{
        if($this->viewers === []){
            return;
        }

        $packet = SetActorDataPacket::create($this->id, $this->createMetadata(), $this->world->getCurrentTick());

        foreach($this->viewers as $viewer){
            $viewer->getNetworkSession()->sendDataPacket($packet);
        }
    }
}