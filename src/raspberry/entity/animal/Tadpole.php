<?php

declare(strict_types=1);

namespace raspberry\entity\animal;

use raspberry\entity\EntityIds;

use raspberry\entity\EntityFactory;

use raspberry\nbt\tag\CompoundTag;

use function max;
use function min;

class Tadpole extends AquaticMob{

    protected const ?int DRY_LIMIT = 160;

    private const int GROWTH_TICKS = 24000;

    protected bool $baby = true;

    private int $age = -self::GROWTH_TICKS;
    private bool $growthPaused = false;

    public function getNetworkTypeId() : string{
        return EntityIds::TADPOLE;
    }

    protected function getBaseWidth() : float{
        return 0.8;
    }

    protected function getBaseHeight() : float{
        return 0.6;
    }

    protected function getDefaultMaxHealth() : float{
        return 6.0;
    }

    protected function getDefaultMovementSpeed() : float{
        return 0.10;
    }

    public function getScale() : float{
        return 1.0;
    }

    public function getXpReward() : int{
        return 0;
    }

    public function tick(int $currentTick) : void{
        parent::tick($currentTick);

        if(!$this->closed && $this->isAlive() && !$this->growthPaused && $this->age < 0 && ++$this->age === 0){
            $frog = EntityFactory::create(EntityIds::FROG, $this->world, $this->position, $this->yaw);
            $frog?->setNameTag($this->getNameTag(), $this->isNameTagVisible());
            $this->close();
        }
    }

    public function writeBucketData(CompoundTag $tag) : void{
        parent::writeBucketData($tag);
        $tag->setInt("Age", $this->age)->setByte("IsBaby", $this->baby ? 1 : 0)->setByte("GrowthPaused", $this->growthPaused ? 1 : 0);
    }

    public function readBucketData(CompoundTag $tag, bool $fromItem = true) : void{
        parent::readBucketData($tag, $fromItem);
        $this->age = max(-self::GROWTH_TICKS, min(-1, $tag->getInt("Age", -self::GROWTH_TICKS)));
        $this->baby = true;
        $this->growthPaused = $tag->getByte("GrowthPaused", 0) !== 0;
    }
}