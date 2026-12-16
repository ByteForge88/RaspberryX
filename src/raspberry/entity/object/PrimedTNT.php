<?php

declare(strict_types=1);

namespace raspberry\entity\object;

use raspberry\entity\Entity;
use raspberry\entity\EntityIds;

use raspberry\event\entity\ExplosionPrimeEvent;

use raspberry\math\Vector3;

use raspberry\network\mcpe\protocol\SetActorDataPacket;
use raspberry\network\mcpe\protocol\types\EntityMetadata;

use raspberry\world\Explosion;
use raspberry\world\GameRules;
use raspberry\world\World;

use function cos;
use function mt_getrandmax;
use function mt_rand;
use function sin;

use const M_PI;

class PrimedTNT extends Entity{
    use BlockPhysics;

    public const float SIZE = 0.98;

    public const int DEFAULT_FUSE = 80;

    public const float EXPLOSION_RADIUS = 4.0;

    private const float GRAVITY = 0.04;
    private const float DRAG = 0.02;

    private int $fuse;

    private bool $fuseStarted = false;

    private bool $viewersUpdated = false;

    public function __construct(World $world, Vector3 $position, int $fuse = self::DEFAULT_FUSE){
        $this->fuse = $fuse;

        $angle = mt_rand() / mt_getrandmax() * M_PI * 2;
        $this->motion = new Vector3(-sin($angle) * 0.02, 0.2, -cos($angle) * 0.02);

        parent::__construct($world, $position);
    }

    public function getNetworkTypeId() : string{
        return EntityIds::TNT;
    }

    public function getWidth() : float{
        return self::SIZE;
    }

    public function getHeight() : float{
        return self::SIZE;
    }

    public function getNetworkOffset() : float{
        return self::SIZE / 2;
    }

    public function getFuse() : int{
        return $this->fuse;
    }

    public function createMetadata() : EntityMetadata{
        $metadata = new EntityMetadata();
        $metadata->setFlag(EntityMetadata::FLAG_HAS_GRAVITY);
        $metadata->setFlag(EntityMetadata::FLAG_HAS_COLLISION);
        $metadata->setFlag(EntityMetadata::FLAG_IGNITED, $this->fuseStarted);
        $metadata->setFlag(EntityMetadata::FLAG_USES_LEGACY_FRICTION);
        $metadata->setInt(EntityMetadata::KEY_FUSE_TIME, $this->fuseStarted ? $this->fuse : -1);
        $metadata->setFloat(EntityMetadata::KEY_SCALE, 1.0);
        $metadata->setFloat(EntityMetadata::KEY_WIDTH, self::SIZE);
        $metadata->setFloat(EntityMetadata::KEY_HEIGHT, self::SIZE);
        return $metadata;
    }

    public function tick(int $currentTick) : void{
        if($this->closed){
            return;
        }

        if(!$this->world->isChunkLoaded($this->position->getChunkX(), $this->position->getChunkZ())){
            return;
        }

        if(!$this->viewersUpdated || $currentTick % 20 === 0){
            $this->viewersUpdated = true;
            $this->updateViewers();
        }

        $this->fall(self::GRAVITY, self::DRAG, 0.7);

        --$this->fuse;

        // Bedrock starts the flash with an ignition update after the actor spawns.
        $igniting = !$this->fuseStarted;
        $this->fuseStarted = true;

        if($this->viewers !== []){
            $metadata = $igniting ? $this->createMetadata() : new EntityMetadata();
            $metadata->setInt(EntityMetadata::KEY_FUSE_TIME, $this->fuse);
            $packet = SetActorDataPacket::create($this->id, $metadata, 0);

            foreach($this->viewers as $viewer){
                $viewer->getNetworkSession()->sendDataPacket($packet);
            }
        }

        if($this->fuse > 0){
            return;
        }

        $this->close();

        if(!$this->world->getGameRules()->getBool(GameRules::TNT_EXPLODES)){
            return;
        }

        $event = new ExplosionPrimeEvent($this, self::EXPLOSION_RADIUS);
        $event->call();

        if($event->isCancelled()){
            return;
        }

        $explosion = new Explosion($this->world, $this->position->add(0, self::SIZE / 16, 0), $event->getRadius(), $this);
        $explosion->setBlockBreaking($event->isBlockBreaking());
        $explosion->explode();
    }
}