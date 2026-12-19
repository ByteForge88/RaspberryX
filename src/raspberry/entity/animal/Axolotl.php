<?php

declare(strict_types=1);

namespace raspberry\entity\animal;

use raspberry\entity\EntityIds;

use raspberry\entity\ai\Behavior;

use raspberry\math\Vector3;

use raspberry\nbt\tag\CompoundTag;
use raspberry\nbt\tag\StringTag;

use raspberry\world\World;

use function max;
use function min;
use function mt_rand;

class Axolotl extends AquaticMob{

    protected const int MAX_VARIANT = 4;
    protected const ?int DRY_LIMIT = 6000;
    protected const float DRY_DAMAGE = 1.0;

    private const int GROWTH_TICKS = 24000;
    private const array COLORS = ["lucy", "cyan", "gold", "wild", "blue"];

    private int $age = 0;
    private bool $growthPaused = false;

    public function __construct(World $world, Vector3 $position, float $yaw = 0.0){
        $this->variant = mt_rand(0, 3);
        parent::__construct($world, $position, $yaw);
    }

    public function getNetworkTypeId() : string{
        return EntityIds::AXOLOTL;
    }

    protected function getBaseWidth() : float{
        return 0.75;
    }

    protected function getBaseHeight() : float{
        return 0.42;
    }

    protected function getDefaultMaxHealth() : float{
        return 14.0;
    }

    protected function getDefaultMovementSpeed() : float{
        return 0.20;
    }

    public function getBehaviors() : array{
        return [...parent::getBehaviors(), Behavior::randomStroll(5, 0.6)];
    }

    protected function isHydrated() : bool{
        return parent::isHydrated() ||
            $this->world->isRainingAt($this->position->getFloorX(), $this->position->getFloorY(), $this->position->getFloorZ());
    }

    public function setBaby(bool $baby) : void{
        $this->age = $baby ? ($this->age < 0 ? $this->age : -self::GROWTH_TICKS) : 0;
        parent::setBaby($baby);
    }

    public function tick(int $currentTick) : void{
        parent::tick($currentTick);

        if(!$this->closed && $this->isAlive() && !$this->growthPaused && $this->age < 0 && ++$this->age === 0){
            $this->setBaby(false);
        }
    }

    public function writeBucketData(CompoundTag $tag) : void{
        parent::writeBucketData($tag);
        $tag->setInt("Age", $this->age)->setByte("IsBaby", $this->baby ? 1 : 0)->setByte("GrowthPaused", $this->growthPaused ? 1 : 0);
    }

    public function readBucketData(CompoundTag $tag, bool $fromItem = true) : void{
        parent::readBucketData($tag, $fromItem);
        $baby = $tag->getByte("IsBaby");

        if($baby === null){
            foreach($tag->getListTag("definitions")?->getValue() ?? [] as $definition){
                if($definition instanceof StringTag){
                    $baby = match($definition->getValue()){
                        "+axolotl_baby" => 1,
                        "-axolotl_baby", "+axolotl_adult" => 0,
                        default => $baby
                    };
                }
            }
        }

        $this->age = max(-self::GROWTH_TICKS, min(0, $tag->getInt("Age", $baby === 1 ? -self::GROWTH_TICKS : 0)));
        $this->baby = $this->age < 0 || $baby === 1;

        if($this->baby && $this->age === 0){
            $this->age = -1;
        }

        $this->growthPaused = $tag->getByte("GrowthPaused", 0) !== 0;
    }

    public function getBucketDefinitions() : array{
        return [
            EntityIds::AXOLOTL,
            $this->isBaby() ? "axolotl_baby" : "axolotl_adult",
            "axolotl_in_water",
            "axolotl_" . self::COLORS[$this->variant]
        ];
    }
}