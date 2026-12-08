<?php

declare(strict_types=1);

namespace raspberry\entity\projectile;

use raspberry\entity\Entity;
use raspberry\entity\EntityIds;

use raspberry\math\Vector3;

use raspberry\network\mcpe\protocol\LevelEventPacket;
use raspberry\network\mcpe\protocol\types\EntityMetadata;
use raspberry\network\mcpe\protocol\types\LevelEvent;
use raspberry\network\mcpe\protocol\types\ParticleType;

use raspberry\world\World;

class Snowball extends Throwable{

    private const int IMPACT_PARTICLES = 6;

    public function __construct(World $world, Vector3 $position, Vector3 $motion, ?Entity $owner, bool $spawn = true){
        parent::__construct($world, $position, $motion, $owner, false);

        if($spawn){
            $this->spawn();
        }
    }

    public function spawn() : bool{
        if(!parent::spawn()){
            return false;
        }

        $this->updateViewers();
        return true;
    }

    public function getNetworkTypeId() : string{
        return EntityIds::SNOWBALL;
    }

    public function createMetadata() : EntityMetadata{
        $metadata = parent::createMetadata();
        $metadata->setFlag(EntityMetadata::FLAG_INVISIBLE, $this->owner !== null);
        return $metadata;
    }

    protected function onBreak(Vector3 $point) : void{
        // The generic spawn event numbers particles from one.
        $packet = LevelEventPacket::create(LevelEvent::PARTICLE_GENERIC_SPAWN, $point->x, $point->y, $point->z, ParticleType::SNOWBALL_POOF + 1);

        for($i = 0; $i < self::IMPACT_PARTICLES; ++$i){
            $this->world->broadcastPacket($point->getFloorX(), $point->getFloorZ(), $packet);
        }
    }
}
