<?php

declare(strict_types=1);

namespace raspberry\entity\projectile;

use raspberry\block\BlockCollision;
use raspberry\block\BlockProperties;
use raspberry\block\BlockState;

use raspberry\entity\Living;
use raspberry\entity\Mob;
use raspberry\entity\damage\DamageSource;

use raspberry\math\Vector3;

use raspberry\network\mcpe\protocol\LevelEventPacket;
use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\SetActorDataPacket;
use raspberry\network\mcpe\protocol\types\EntityMetadata;
use raspberry\network\mcpe\protocol\types\LevelEvent;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use raspberry\player\Player;

use raspberry\world\GameRules;

use function str_ends_with;

/**
 * Thrown items with a brief period of invisibility at launch.
 */
abstract class Throwable extends Projectile{

    public const float VELOCITY = 1.5;

    private const int HIDDEN_LAUNCH_TICKS = 1;
    private const int REAPPEAR_SOUND_TICK = 2;
    private const int IMPACT_PARTICLES = 6;

    public function spawn() : bool{
        if(!parent::spawn()){
            return false;
        }

        $this->updateViewers();
        $this->playVisibilitySound(LevelSoundEvent::DISAPPEARED);
        return true;
    }

    public function createMetadata() : EntityMetadata{
        $metadata = parent::createMetadata();
        $visible = $this->age >= self::HIDDEN_LAUNCH_TICKS;
        $metadata->setFlag(EntityMetadata::FLAG_INVISIBLE, !$visible);
        $metadata->setFlag(EntityMetadata::FLAG_SHOW_NAME, $visible);
        $metadata->setFlag(EntityMetadata::FLAG_MOVING, $visible);
        $metadata->setLong(EntityMetadata::KEY_OWNER, -1);
        return $metadata;
    }

    public function tick(int $currentTick) : void{
        parent::tick($currentTick);

        if($this->age === self::HIDDEN_LAUNCH_TICKS && !$this->closed){
            $packet = SetActorDataPacket::create($this->id, $this->createMetadata(), $currentTick);

            foreach($this->viewers as $viewer){
                $viewer->getNetworkSession()->sendDataPacket($packet);
            }
        }

        if($this->age === self::REAPPEAR_SOUND_TICK && !$this->closed){
            $this->playVisibilitySound(LevelSoundEvent::REAPPEARED);
        }
    }

    private function playVisibilitySound(string $sound) : void{
        $point = $this->position;
        $packet = LevelSoundEventPacket::create($sound, $point->x, $point->y + $this->getHeight() / 2, $point->z);
        $packet->entityType = $this->getNetworkTypeId();
        $packet->entityUniqueId = $this->id;
        $this->world->broadcastPacket($point->getFloorX(), $point->getFloorZ(), $packet);
    }

    protected function getGravity() : float{
        return 0.03;
    }

    protected function getDrag() : float{
        return $this->isInWater() ? 0.6 : 0.99;
    }

    protected function getHitMargin() : float{
        return 0.0;
    }

    protected function getImpactDamage(Living $target) : float{
        return 0.0;
    }

    private function canAffect(Living $target) : bool{
        if($target instanceof Player){
            $owner = $this->getOwner();

            return !$target->getGameMode()->isInvulnerable() && (!$owner instanceof Player || $owner === $target ||
                ($this->world->getGameRules()->getBool(GameRules::PVP) && $owner->getNetworkSession()->getServer()->isPvpEnabled()));
        }

        return !$target instanceof Mob || !$target->isInvulnerable();
    }

    protected function onHitEntity(Living $target, Vector3 $point) : void{
        $this->applyEntityImpact($target);
        $this->onBreak($point);
        $this->close();
    }

    protected function applyEntityImpact(Living $target) : void{
        if($this->canAffect($target)){
            $damage = $this->getImpactDamage($target);

            if($damage === 0.0 || $target->damage(new DamageSource(DamageSource::CAUSE_PROJECTILE, $damage, $this->getOwner() ?? $this))){
                $target->knockBack($this->motion->x, $this->motion->z);

                if($damage === 0.0 && $target instanceof Mob){
                    $this->world->getMobEngine()->hurt($target, $this->getOwner());
                }
            }
        }
    }

    protected function onHitBlock(int $x, int $y, int $z, Vector3 $point) : void{
        $this->onBreak($point);
        $this->close();
    }

    protected function getBlockImpact(BlockState $block, int $x, int $y, int $z, Vector3 $point) : ?Vector3{
        $bottom = $y;
        $top = $y + 1;
        $name = $block->getName();

        if(str_ends_with($name, "_slab") && !BlockCollision::isDoubleSlab($name) && $block->hasProperty(BlockProperties::MINECRAFT_VERTICAL_HALF)){
            if($block->getProperty(BlockProperties::MINECRAFT_VERTICAL_HALF) === "top"){
                $bottom += 0.5;
            }else{
                $top -= 0.5;
            }

            if($point->y < $bottom || $point->y >= $top){
                return null;
            }
        }

        if($this->position->getFloorX() === $x && $this->position->getFloorZ() === $z &&
            $this->position->y >= $bottom && $this->position->y < $top){
            return $this->position;
        }

        return self::getBoxEntryPoint($x, $bottom, $top, $z, $point, $this->motion);
    }

    protected function getImpactParticleData() : ?int{
        return null;
    }

    protected function onBreak(Vector3 $point) : void{
        $data = $this->getImpactParticleData();

        if($data === null){
            return;
        }

        $packet = LevelEventPacket::create(LevelEvent::PARTICLE_GENERIC_SPAWN, $point->x, $point->y, $point->z, $data);

        for($i = 0; $i < self::IMPACT_PARTICLES; ++$i){
            $this->world->broadcastPacket($point->getFloorX(), $point->getFloorZ(), $packet);
        }
    }
}