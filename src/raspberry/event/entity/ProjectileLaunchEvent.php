<?php

declare(strict_types=1);

namespace raspberry\event\entity;

use raspberry\block\entity\Dispenser;

use raspberry\entity\Entity;
use raspberry\entity\Living;
use raspberry\entity\object\ThrownPotion;
use raspberry\entity\projectile\FireworkRocket;
use raspberry\entity\projectile\Projectile;

use raspberry\event\Cancellable;
use raspberry\event\CancellableTrait;

class ProjectileLaunchEvent extends EntityEvent implements Cancellable{
    use CancellableTrait;

    private ?Dispenser $dispenser;

    public function __construct(Projectile|ThrownPotion|FireworkRocket $projectile, ?Dispenser $dispenser = null){
        $this->dispenser = $dispenser;

        $this->entity = $projectile;
    }

    public function getEntity() : Projectile|ThrownPotion|FireworkRocket{
        return $this->entity;
    }

    public function getShooter() : ?Entity{
        return $this->getEntity()->getOwner();
    }

    public function getDispenser() : ?Dispenser{
        return $this->dispenser;
    }

    /** @internal */
    public static function launch(Projectile|ThrownPotion|FireworkRocket $projectile, ?Dispenser $dispenser = null) : bool{
        if(self::canLaunch($projectile, $dispenser) && $projectile->spawn()){
            return true;
        }

        $projectile->close();
        return false;
    }

    /** @internal */
    public static function canLaunch(Projectile|ThrownPotion|FireworkRocket $projectile, ?Dispenser $dispenser = null) : bool{
        $world = $projectile->getWorld();
        $shooter = $projectile->getOwner();

        if(self::hasHandlers()){
            $inventory = $dispenser?->getInventory();
            $contents = $inventory?->getContents(true) ?? [];
            $checkDispenser = $dispenser !== null && $world->getBlockEntity($dispenser->getX(), $dispenser->getY(), $dispenser->getZ()) === $dispenser;
            $event = new self($projectile, $dispenser);
            $event->call();

            if($event->isCancelled() || $world->isClosed() || ($checkDispenser &&
                (!$world->isChunkLoaded($dispenser->getX() >> 4, $dispenser->getZ() >> 4) ||
                $world->getBlockEntity($dispenser->getX(), $dispenser->getY(), $dispenser->getZ()) !== $dispenser))){
                return false;
            }

            foreach($contents as $slot => $item){
                if(!$item->equals($inventory->getItem($slot))){
                    return false;
                }
            }
        }

        return !$projectile->isClosed() && $projectile->getWorld() === $world && !$world->isClosed() &&
            ($shooter === null || (!$shooter->isClosed() && $shooter->getWorld() === $world && (!$shooter instanceof Living || $shooter->isAlive())));
    }
}