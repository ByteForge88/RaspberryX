<?php

declare(strict_types=1);

namespace raspberry\entity\projectile;

use raspberry\entity\EntityIds;
use raspberry\entity\Living;
use raspberry\entity\object\ExperienceOrb;

use raspberry\item\Potion;

use raspberry\math\Vector3;

use raspberry\network\mcpe\protocol\LevelEventPacket;
use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\types\EntityMetadata;
use raspberry\network\mcpe\protocol\types\LevelEvent;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use function mt_rand;

class ExperienceBottle extends Throwable{

    public const float VELOCITY = 0.5;
    public const float ANGLE_OFFSET = -20.0;

    private const float GRAVITY = 0.05;

    public function getNetworkTypeId() : string{
        return EntityIds::XP_BOTTLE;
    }

    public function createMetadata() : EntityMetadata{
        $metadata = parent::createMetadata();
        $metadata->setFlag(EntityMetadata::FLAG_ENCHANTED);
        return $metadata;
    }

    protected function getGravity() : float{
        return self::GRAVITY;
    }

    protected function getDrag() : float{
        $next = $this->position->add($this->motion->x, $this->motion->y, $this->motion->z);
        return $this->isWaterAt($next) ? 0.6 : 0.99;
    }

    protected function onHitEntity(Living $target, Vector3 $point) : void{
        $this->shatter($point);
    }

    protected function onHitBlock(int $x, int $y, int $z, Vector3 $point) : void{
        $this->shatter($point);
    }

    private function shatter(Vector3 $at) : void{
        $x = $at->getFloorX();
        $z = $at->getFloorZ();
        $this->world->broadcastPacket($x, $z, LevelEventPacket::create(LevelEvent::PARTICLES_POTION_SPLASH, $at->x, $at->y, $at->z, -16777216 | Potion::WATER_COLOR));
        $sound = LevelSoundEventPacket::create(LevelSoundEvent::LAND, $at->x, $at->y, $at->z);
        $sound->entityType = $this->getNetworkTypeId();
        $sound->entityUniqueId = $this->id;
        $this->world->broadcastPacket($x, $z, $sound);

        ExperienceOrb::award($this->world, $at, mt_rand(3, 11));
        $this->close();
    }
}