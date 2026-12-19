<?php

declare(strict_types=1);

namespace raspberry\entity\projectile;

use raspberry\Server;

use raspberry\entity\Entity;
use raspberry\entity\EntityIds;
use raspberry\entity\animal\Chicken;

use raspberry\item\ItemIds;

use raspberry\math\Vector3;

use raspberry\network\mcpe\protocol\types\ParticleType;

use raspberry\world\World;
use raspberry\world\biome\ClimateVariant;

use function mt_getrandmax;
use function mt_rand;

class Egg extends Throwable{

    private ClimateVariant $variant;

    public function __construct(World $world, Vector3 $position, Vector3 $motion, ?Entity $owner, ClimateVariant $variant = ClimateVariant::TEMPERATE, bool $spawn = true){
        $this->variant = $variant;

        parent::__construct($world, $position, $motion, $owner, $spawn);
    }

    public static function getVariant(string $itemId) : ?ClimateVariant{
        return match($itemId){
            ItemIds::EGG => ClimateVariant::TEMPERATE,
            ItemIds::BROWN_EGG => ClimateVariant::WARM,
            ItemIds::BLUE_EGG => ClimateVariant::COLD,
            default => null
        };
    }

    public function getNetworkTypeId() : string{
        return EntityIds::EGG;
    }

    public function getSyncedProperties() : array{
        return ["minecraft:climate_variant" => $this->variant->value];
    }

    protected function getImpactParticleData() : int{
        $id = match($this->variant){
            ClimateVariant::COLD => ItemIds::BLUE_EGG,
            ClimateVariant::WARM => ItemIds::BROWN_EGG,
            default => ItemIds::EGG
        };

        $runtimeId = Server::getInstance()->getItemTypeDictionary()->getRuntimeId($id);
        return (($runtimeId ?? 0) << 16) | (ParticleType::ICON_CRACK + 1);
    }

    /**
     * One in 8 eggs hatches a chick, and one in 32 of those four.
     */
    protected function onBreak(Vector3 $point) : void{
        parent::onBreak($point);

        if(mt_rand(0, 7) !== 0){
            return;
        }

        $chicks = mt_rand(0, 31) === 0 ? 4 : 1;

        for($i = 0; $i < $chicks; ++$i){
            $chick = new Chicken($this->world, $point, mt_rand() / mt_getrandmax() * 360.0, $this->variant);
            $chick->setBaby(true);
        }
    }
}