<?php

declare(strict_types=1);

namespace raspberry\entity\animal;

use raspberry\entity\EntityIds;

use raspberry\item\ItemIds;

use raspberry\math\Vector3;

use raspberry\nbt\tag\CompoundTag;

use raspberry\network\mcpe\protocol\types\EntityMetadata;

use raspberry\world\World;

use function max;
use function min;
use function mt_rand;

class TropicalFish extends AquaticMob{

    protected const ?string DROP = ItemIds::TROPICAL_FISH;
    protected const int MAX_VARIANT = 1;

    private const array COLORS = [
        "white", "orange", "magenta", "lightblue", "yellow", "lightgreen", "pink", "gray",
        "silver", "cyan", "purple", "blue", "brown", "green", "red", "black"
    ];

    private int $markVariant;
    private int $color;
    private int $color2;

    public function __construct(World $world, Vector3 $position, float $yaw = 0.0){
        $this->variant = mt_rand(0, 1);
        $this->markVariant = mt_rand(0, 5);
        $this->color = mt_rand(0, 15);
        $this->color2 = mt_rand(0, 15);

        parent::__construct($world, $position, $yaw);
    }

    public function getNetworkTypeId() : string{
        return EntityIds::TROPICALFISH;
    }

    protected function getBaseWidth() : float{
        return 0.4;
    }

    protected function getBaseHeight() : float{
        return 0.4;
    }

    protected function getDefaultMaxHealth() : float{
        return 3.0;
    }

    protected function getDefaultMovementSpeed() : float{
        return 0.12;
    }

    public function getScale() : float{
        return 1.3;
    }

    public function createMetadata() : EntityMetadata{
        $metadata = parent::createMetadata();
        $metadata->setInt(EntityMetadata::KEY_MARK_VARIANT, $this->markVariant);
        $metadata->setByte(EntityMetadata::KEY_COLOR_INDEX, $this->color);
        $metadata->setByte(EntityMetadata::KEY_COLOR_TWO_INDEX, $this->color2);
        return $metadata;
    }

    public function writeBucketData(CompoundTag $tag) : void{
        parent::writeBucketData($tag);
        $tag->setInt("MarkVariant", $this->markVariant)->setByte("Color", $this->color)->setByte("Color2", $this->color2);
    }

    public function readBucketData(CompoundTag $tag, bool $fromItem = true) : void{
        parent::readBucketData($tag, $fromItem);
        $this->markVariant = max(0, min(5, $tag->getInt("MarkVariant", 0)));
        $this->color = max(0, min(15, $tag->getByte("Color", 0)));
        $this->color2 = max(0, min(15, $tag->getByte("Color2", 0)));
    }

    public function getBucketDefinitions() : array{
        return [
            EntityIds::TROPICALFISH,
            "minecraft:tropicalfish_variant_" . ($this->variant === 0 ? "a" : "b"),
            "minecraft:tropicalfish_variant_pattern_" . ($this->markVariant + 1),
            "minecraft:tropicalfish_base_" . self::COLORS[$this->color],
            "minecraft:tropicalfish_pattern_" . self::COLORS[$this->color2]
        ];
    }
}