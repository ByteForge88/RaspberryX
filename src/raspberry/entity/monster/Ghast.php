<?php

declare(strict_types=1);

namespace raspberry\entity\monster;

use raspberry\entity\EntityIds;
use raspberry\entity\Living;
use raspberry\entity\ai\Behavior;
use raspberry\entity\damage\DamageSource;
use raspberry\entity\projectile\GhastFireball;

use raspberry\event\entity\ProjectileLaunchEvent;

use raspberry\item\Item;
use raspberry\item\ItemIds;

use raspberry\network\mcpe\protocol\types\EntityMetadata;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use function hypot;

class Ghast extends Monster{

    private const int MIN_FLOAT_TICKS = 40;
    private const int MAX_FLOAT_TICKS = 140;

    private const float SEARCH_RANGE = 28.0;
    private const float FOLLOW_RANGE = 64.0;

    private const int WARN_TICK = 20;
    private const int SHOOT_TICK = 40;
    private const int ATTACK_COOLDOWN = 41;

    private bool $chargingFireball = false;

    public function getNetworkTypeId() : string{
        return EntityIds::GHAST;
    }

    protected function getBaseWidth() : float{
        return 4.02;
    }

    protected function getBaseHeight() : float{
        return 4.0;
    }

    protected function getDefaultMaxHealth() : float{
        return 10.0;
    }

    protected function getDefaultMovementSpeed() : float{
        return 0.03;
    }

    protected function getAttackDamage() : float{
        return 0.0;
    }

    protected function getAiFlags() : int{
        return self::AI_FLYING;
    }

    public function getBehaviors() : array{
        return [
            Behavior::float(0),
            Behavior::hurtByTarget(1, self::FOLLOW_RANGE),
            Behavior::fireballAttack(1, self::FOLLOW_RANGE, self::WARN_TICK, self::SHOOT_TICK, self::ATTACK_COOLDOWN),
            Behavior::flyingTarget(2, self::SEARCH_RANGE),
            Behavior::floatWander(2, self::MIN_FLOAT_TICKS, self::MAX_FLOAT_TICKS, $this->world->getMinY(), $this->world->getMaxY() + 1)
        ];
    }

    public function createMetadata() : EntityMetadata{
        $metadata = parent::createMetadata();
        $metadata->setFlag(EntityMetadata::FLAG_CAN_CLIMB, false);
        $metadata->setFlag(EntityMetadata::FLAG_FLY);
        $metadata->setFlag(EntityMetadata::FLAG_WALK);
        $metadata->setFlag(EntityMetadata::FLAG_FIRE_IMMUNE);
        $metadata->setFlag(EntityMetadata::FLAG_HIDDEN_WHEN_INVISIBLE);
        $metadata->setFlag(EntityMetadata::FLAG_USES_LEGACY_FRICTION);
        $target = $this->getTarget();
        $charging = $target !== null && !$this->isStationary() && $this->isAlive() && $this->chargingFireball;
        $metadata->setFlag(EntityMetadata::FLAG_CHARGED, $charging);
        $metadata->setByte(EntityMetadata::KEY_CHARGE_AMOUNT, $charging ? 1 : 0);
        $metadata->setFlag(EntityMetadata::FLAG_FACING_TARGET_TO_RANGE_ATTACK, $target !== null);
        $metadata->setLong(EntityMetadata::KEY_TARGET, $target?->getId() ?? 0);
        return $metadata;
    }

    public function onEngineEvent(int $kind, float $value, int $x, int $y, int $z, int $other) : void{
        if($this->isStationary() || !$this->isAlive()){
            return;
        }

        if($kind === self::EVENT_USE_ITEM){
            $this->chargingFireball = $value > 0.0;
            $this->sendMetadata();

            if($this->chargingFireball){
                $this->playSound(LevelSoundEvent::WARN);
            }

            return;
        }

        if($kind === self::EVENT_SHOOT){
            $target = $this->getTarget();

            if($target !== null && $target->getId() === $other && $target->getWorld() === $this->world){
                $this->shootFireball($target);
            }

            return;
        }

        parent::onEngineEvent($kind, $value, $x, $y, $z, $other);

        if($kind === self::EVENT_TARGET){
            $this->chargingFireball = false;
            $this->sendMetadata();

            if($this->getTarget() !== null){
                $this->playSound(LevelSoundEvent::MOB_WARNING);
            }
        }
    }

    private function shootFireball(Living $target) : void{
        $start = $this->position->add(0.0, 0.5, 0.0);
        $aim = $target->getPosition()->add(0.0, $target->getHeight() / 2, 0.0);
        $dx = $aim->x - $start->x;
        $dy = $aim->y - $start->y;
        $dz = $aim->z - $start->z;
        $horizontal = hypot($dx, $dz);
        $origin = $horizontal > 1.0e-7 ? $start->add($dx / $horizontal, 0.0, $dz / $horizontal) : $start;
        $motion = GhastFireball::aim($dx, $dy, $dz, GhastFireball::LAUNCH_SPEED, 0.0);
        $fireball = new GhastFireball($this->world, $origin, $motion, $this, spawn: false);

        if(ProjectileLaunchEvent::launch($fireball)){
            $this->playSound(LevelSoundEvent::SHOOT);
        }
    }

    public function setOnFire(int $seconds) : void{
    }

    protected function canBeDamagedBy(DamageSource $source) : bool{
        return !$source->isFire() && $source->getCause() !== DamageSource::CAUSE_FALL && parent::canBeDamagedBy($source);
    }

    protected function getDrops(int $looting) : array{
        $drops = [];

        foreach([ItemIds::GHAST_TEAR => 1, ItemIds::GUNPOWDER => 2] as $id => $max){
            $count = self::lootCount(0, $max, $looting);

            if($count > 0){
                $drops[] = new Item($id, $count);
            }
        }

        return $drops;
    }
}