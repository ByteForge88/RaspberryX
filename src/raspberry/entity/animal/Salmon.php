<?php

declare(strict_types=1);

namespace raspberry\entity\animal;

use raspberry\entity\EntityIds;

use raspberry\item\ItemIds;

use raspberry\math\Vector3;

use raspberry\nbt\tag\CompoundTag;
use raspberry\nbt\tag\StringTag;

use raspberry\world\World;

use function mt_rand;

class Salmon extends AquaticMob{

    protected const ?string DROP = ItemIds::SALMON;

    private float $size;

    public function __construct(World $world, Vector3 $position, float $yaw = 0.0){
        $roll = mt_rand(1, 95);
        $this->size = $roll <= 30 ? 0.5 : ($roll <= 80 ? 1.0 : 1.5);

        parent::__construct($world, $position, $yaw);
    }

    public function getNetworkTypeId() : string{
        return EntityIds::SALMON;
    }

    protected function getBaseWidth() : float{
        return 0.5;
    }

    protected function getBaseHeight() : float{
        return 0.5;
    }

    protected function getDefaultMaxHealth() : float{
        return 3.0;
    }

    protected function getDefaultMovementSpeed() : float{
        return 0.12;
    }

    public function getScale() : float{
        return $this->size;
    }

    public function writeBucketData(CompoundTag $tag) : void{
        parent::writeBucketData($tag);
        $tag->setFloat("SizeScale", $this->size);
    }

    public function readBucketData(CompoundTag $tag, bool $fromItem = true) : void{
        parent::readBucketData($tag, $fromItem);
        $size = $tag->getFloat("SizeScale");

        foreach($tag->getListTag("definitions")?->getValue() ?? [] as $definition){
            if(!$definition instanceof StringTag){
                continue;
            }

            $size = match($definition->getValue()){
                "+scale_small" => 0.5,
                "+scale_normal" => 1.0,
                "+scale_large" => 1.5,
                default => $size
            };
        }

        $this->size = match($size){
            0.5, 1.0, 1.5 => $size,
            default => $fromItem ? 1.0 : $this->size
        };
    }

    public function getBucketDefinitions() : array{
        return [EntityIds::SALMON, match($this->getScale()){
            0.5 => "scale_small",
            1.5 => "scale_large",
            default => "scale_normal"
        }];
    }
}