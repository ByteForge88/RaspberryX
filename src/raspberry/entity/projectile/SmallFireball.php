<?php

declare(strict_types=1);

namespace raspberry\entity\projectile;

use raspberry\block\BlockIds;
use raspberry\block\BlockProperties;
use raspberry\block\Fire;
use raspberry\block\NetherPortals;
use raspberry\block\TNT;
use raspberry\block\growth\Nearby;

use raspberry\entity\EntityIds;
use raspberry\entity\Living;
use raspberry\entity\Mob;
use raspberry\entity\damage\DamageSource;

use raspberry\event\block\BlockIgniteEvent;

use raspberry\math\Vector3;

use raspberry\network\mcpe\protocol\types\EntityMetadata;

use raspberry\world\GameRules;
use raspberry\world\liquid\LiquidEngine;

use function preg_match;

class SmallFireball extends Projectile{

    public const float VELOCITY = 1.3;

    private const float SIZE = 0.31;
    private const float IMPACT_DAMAGE = 5.0;
    private const int FIRE_SECONDS = 5;

    public function getNetworkTypeId() : string{
        return EntityIds::SMALL_FIREBALL;
    }

    public function getWidth() : float{
        return self::SIZE;
    }

    public function getHeight() : float{
        return self::SIZE;
    }

    protected function getGravity() : float{
        return 0.0;
    }

    protected function getDrag() : float{
        return 1.0;
    }

    public function createMetadata() : EntityMetadata{
        $metadata = parent::createMetadata();
        $metadata->setFlag(EntityMetadata::FLAG_HAS_GRAVITY, false);
        return $metadata;
    }

    protected function onHitEntity(Living $target, Vector3 $point) : void{
        if($target->damage(new DamageSource(DamageSource::CAUSE_PROJECTILE, self::IMPACT_DAMAGE, $this->getOwner() ?? $this, fire: true))){
            $target->setOnFire(self::FIRE_SECONDS);

            if($target->wasLastHitFresh()){
                $target->knockBack($this->motion->x, $this->motion->z);
            }
        }

        $this->close();
    }

    protected function onHitBlock(int $x, int $y, int $z, Vector3 $point) : void{
        $world = $this->world;
        $rules = $world->getGameRules();
        $from = $this->position;

        // A blocked nozzle consumes the shot without lighting the block obstructing it.
        if(($from->getFloorX() === $x && $from->getFloorY() === $y && $from->getFloorZ() === $z) ||
            ($this->getOwner() instanceof Mob && !$rules->getBool(GameRules::MOB_GRIEFING))){
            $this->close();
            return;
        }

        $hit = $world->getBlock($x, $y, $z);
        $name = $hit->getName();

        if(preg_match('/^minecraft:(\w+_)?candle(_cake)?$/D', $name) === 1){
            if($hit->getProperty(BlockProperties::LIT) === false && !LiquidEngine::isWaterSource($world->getSecondaryBlock($x, $y, $z))){
                BlockIgniteEvent::ignite($world, $x, $y, $z, $hit->withProperty(BlockProperties::LIT, true), BlockIgniteEvent::CAUSE_FIRE_CHARGE, source: $point);
            }

            $this->close();
            return;
        }

        if($name === BlockIds::TNT && $rules->getBool(GameRules::TNT_EXPLODES)){
            TNT::ignite($world, $x, $y, $z);
        }

        $at = self::getEntryPoint($x, $y, $z, $point, $this->motion);
        [$x, $y, $z] = match(true){
            $at->getFloorX() !== $x => [$at->getFloorX(), $y, $z],
            $at->getFloorY() !== $y => [$x, $at->getFloorY(), $z],
            default => [$x, $y, $at->getFloorZ()]
        };

        if(Nearby::isAir($world, $x, $y, $z) && (Fire::canSurviveAt($world, $x, $y, $z) || NetherPortals::wouldLight($world, $x, $y, $z))){
            BlockIgniteEvent::ignite($world, $x, $y, $z, Fire::stateAt($world, $x, $y, $z), BlockIgniteEvent::CAUSE_FIRE_CHARGE, source: $point);
        }

        $this->close();
    }
}
