<?php

declare(strict_types=1);

namespace raspberry\entity\object;

use raspberry\entity\Entity;
use raspberry\entity\EntityIds;
use raspberry\entity\Living;
use raspberry\entity\effect\EffectInstance;

use raspberry\item\Potion;

use raspberry\math\Vector3;

use raspberry\world\World;

use function abs;

class AreaEffectCloud extends Entity{

    public const int DURATION = 600;

    /** the cloud does nothing for this long after it appears */
    public const int WAIT_TICKS = 5;

    public const float START_RADIUS = 3.0;

    /** each entity it gives effects to makes it smaller */
    public const float RADIUS_ON_USE = -0.5;

    public const float HEIGHT = 0.5;

    private const int APPLY_EVERY = 5;

    /** how long before the same entity is affected again */
    private const int REAPPLY_TICKS = 40;

    private const float MIN_RADIUS = 0.5;

    private int $potionMeta;

    private ?Living $owner;

    /** @var list<EffectInstance> */
    private array $effects;

    private float $radius = self::START_RADIUS;

    /** the radius viewers were last sent */
    private float $sentRadius = self::START_RADIUS;

    private int $age = 0;

    /** @var array<int, int> */
    private array $affected = [];

    public function __construct(World $world, Vector3 $position, int $potionMeta, ?Living $owner){
        $this->potionMeta = $potionMeta;
        $this->owner = $owner;
        $this->effects = Potion::getEffects($potionMeta, 4);

        parent::__construct($world, $position);
    }

    public function getNetworkTypeId() : string{
        return EntityIds::AREA_EFFECT_CLOUD;
    }

    public function getPotionMeta() : int{
        return $this->potionMeta;
    }

    public function getRadius() : float{
        return $this->radius;
    }

    public function getOwner() : ?Living{
        return $this->owner;
    }

    public function tick(int $currentTick) : void{
        if($this->closed){
            return;
        }

        if($this->age === 0){
            $this->updateViewers();
        }

        if(++$this->age >= self::WAIT_TICKS + self::DURATION){
            $this->close();
            return;
        }

        if($this->age > self::WAIT_TICKS){
            $this->radius -= self::START_RADIUS / self::DURATION;
        }

        if($this->radius < self::MIN_RADIUS){
            $this->close();
            return;
        }

        if($this->age >= self::WAIT_TICKS && $this->age % self::APPLY_EVERY === 0){
            $this->applyEffects();

            if($this->closed){
                return;
            }
        }

        if(abs($this->sentRadius - $this->radius) >= 0.1){
            $this->sentRadius = $this->radius;

            foreach($this->viewers as $viewer){
                $viewer->getNetworkSession()->sendEntityMetadata($this);
            }
        }
    }

    private function applyEffects() : void{
        if($this->effects === []){
            return;
        }

        foreach($this->world->getEntities() as $entity){
            if(!$entity instanceof Living || !ThrownPotion::canAffect($entity) || ($this->affected[$entity->getId()] ?? 0) > $this->age){
                continue;
            }

            $target = $entity->getPosition();
            [$dx, $dz] = [$target->x - $this->position->x, $target->z - $this->position->z];

            if($dx * $dx + $dz * $dz > $this->radius ** 2 || $target->y + $entity->getHeight() < $this->position->y - self::HEIGHT || $target->y > $this->position->y + self::HEIGHT){
                continue;
            }

            $applied = false;

            foreach($this->effects as $effect){
                $type = $effect->getEffect();
                if(ThrownPotion::canApplyEffect($type, $entity, $this->owner)){
                    $applied = $entity->getEffects()->add($type->isInstant() ? $effect : clone $effect, false, 0.5, $this->owner) || $applied;
                }
            }

            if(!$applied){
                continue;
            }

            $this->affected[$entity->getId()] = $this->age + self::REAPPLY_TICKS;
            $this->radius += self::RADIUS_ON_USE;

            if($this->radius < self::MIN_RADIUS){
                $this->close();
                return;
            }
        }
    }
}