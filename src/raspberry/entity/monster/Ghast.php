<?php

declare(strict_types=1);

namespace raspberry\entity\monster;

use raspberry\entity\EntityIds;
use raspberry\entity\ai\Behavior;
use raspberry\entity\damage\DamageSource;

use raspberry\item\Item;
use raspberry\item\ItemIds;

use raspberry\network\mcpe\protocol\types\EntityMetadata;

class Ghast extends Monster{

    private const int MIN_FLOAT_TICKS = 40;
    private const int MAX_FLOAT_TICKS = 140;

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
        return $metadata;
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
