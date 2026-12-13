<?php

declare(strict_types=1);

namespace raspberry\event\entity;

use raspberry\entity\Living;
use raspberry\entity\projectile\Arrow;
use raspberry\entity\projectile\FireworkRocket;

use raspberry\event\Cancellable;
use raspberry\event\CancellableTrait;

use raspberry\item\Item;

use raspberry\math\Vector3;

use InvalidArgumentException;

use function is_finite;

class EntityShootBowEvent extends EntityEvent implements Cancellable{
    use CancellableTrait;

    private Item $bow;

    private Arrow|FireworkRocket $projectile;

    private float $force;

    public function __construct(Living $shooter, Item $bow, Arrow|FireworkRocket $projectile, float $force){
        $this->bow = $bow;
        $this->projectile = $projectile;
        $this->force = $force;

        $this->entity = $shooter;
    }

    public function getEntity() : Living{
        return $this->entity;
    }

    public function getBow() : Item{
        return clone $this->bow;
    }

    public function getProjectile() : Arrow|FireworkRocket{
        return $this->projectile;
    }

    public function getForce() : float{
        return $this->force;
    }

    public function setForce(float $force) : void{
        if(!is_finite($force) || $force < 0.0){
            throw new InvalidArgumentException("Shot force must be finite and non-negative");
        }

        $this->force = $force;
    }

    /**
     * @internal
     */
    public static function canShoot(Living $shooter, Item $bow, Arrow|FireworkRocket $projectile, float $force) : bool{
        $world = $projectile->getWorld();

        if(self::hasHandlers()){
            $event = new self($shooter, clone $bow, $projectile, $force);
            $event->call();

            if($event->isCancelled() || $projectile->isClosed()){
                return false;
            }

            if($event->force !== $force){
                $scale = $event->force / $force;
                $motion = $projectile->getMotion();
                $projectile->setMotion(new Vector3($motion->x * $scale, $motion->y * $scale, $motion->z * $scale));
            }
        }

        return $projectile->getWorld() === $world && ProjectileLaunchEvent::canLaunch($projectile);
    }
}