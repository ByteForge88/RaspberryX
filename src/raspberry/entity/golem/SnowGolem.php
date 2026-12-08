<?php

declare(strict_types=1);

namespace raspberry\entity\golem;

use raspberry\Server;

use raspberry\block\BlockIds;
use raspberry\block\BlockSupport;

use raspberry\entity\EntityIds;
use raspberry\entity\Mob;
use raspberry\entity\ai\Behavior;
use raspberry\entity\monster\Monster;
use raspberry\entity\projectile\Projectile;
use raspberry\entity\projectile\Snowball;

use raspberry\event\entity\EntityBlockChangeEvent;
use raspberry\event\entity\ProjectileLaunchEvent;

use raspberry\item\Item;
use raspberry\item\ItemIds;

use raspberry\math\Vector3;

use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use raspberry\world\GameRules;

class SnowGolem extends Mob{

    private const float TARGET_RADIUS = 6.0;
    private const float THROW_RADIUS = 10.0;
    private const int THROW_TICKS = 20;
    private const float MAX_TRAIL_TEMPERATURE = 0.81;

    public function getNetworkTypeId() : string{
        return EntityIds::SNOW_GOLEM;
    }

    protected function getBaseWidth() : float{
        return 0.4;
    }

    protected function getBaseHeight() : float{
        return 1.8;
    }

    protected function getDefaultMaxHealth() : float{
        return 4.0;
    }

    protected function getDefaultMovementSpeed() : float{
        return 0.2;
    }

    protected function getAiFlags() : int{
        return self::AI_AVOID_WATER;
    }

    protected function takesFallDamage() : bool{
        return false;
    }

    public function getBehaviors() : array{
        return [
            Behavior::nearestMonster(1, self::TARGET_RADIUS),
            Behavior::rangedAttack(1, 1.25, self::THROW_TICKS, self::THROW_TICKS, self::THROW_RADIUS),
            Behavior::randomStroll(2, 1.0),
            Behavior::lookAtPlayer(3),
            Behavior::randomLookAround(4)
        ];
    }

    public function tick(int $currentTick) : void{
        parent::tick($currentTick);

        if($this->closed || !$this->isAlive() || !$this->isOnGround() || !$this->world->getGameRules()->getBool(GameRules::MOB_GRIEFING)){
            return;
        }

        $x = $this->position->getFloorX();
        $y = $this->position->getFloorY();
        $z = $this->position->getFloorZ();

        if($y <= $this->world->getMinY() || $y > $this->world->getMaxY() || !$this->world->isChunkLoaded($x >> 4, $z >> 4)){
            return;
        }

        $block = $this->world->getBlock($x, $y, $z);

        if($block->getName() !== BlockIds::AIR || $this->world->getBiome($x, $y, $z)->getTemperatureAt($y) >= self::MAX_TRAIL_TEMPERATURE){
            return;
        }

        $snow = Server::getInstance()->getBlockStateRegistry()->getDefaultState(BlockIds::SNOW_LAYER);

        if(BlockSupport::canStay($this->world, $x, $y, $z, $snow, true)){
            $event = new EntityBlockChangeEvent($this, new Vector3($x, $y, $z), $block, $snow);
            $event->call();

            if(!$event->isCancelled()){
                $this->world->setBlock($x, $y, $z, $event->getNewState());
            }
        }
    }

    public function onEngineEvent(int $kind, float $value, int $x, int $y, int $z, int $other) : void{
        if($kind !== self::EVENT_SHOOT){
            parent::onEngineEvent($kind, $value, $x, $y, $z, $other);
            return;
        }

        $target = $this->world->getEntity($other);

        if(!$target instanceof Monster || !$target->isAlive() || $target->isClosed()){
            return;
        }

        $from = $this->getEyePosition()->add(0, -0.1, 0);
        $to = $target->getPosition()->add(0, $target->getHeight() / 2, 0);
        $motion = Projectile::aim($to->x - $from->x, $to->y - $from->y, $to->z - $from->z, Snowball::VELOCITY, 1.0);
        if(ProjectileLaunchEvent::launch(new Snowball($this->world, $from, $motion, $this, spawn: false))){
            $this->playSound(LevelSoundEvent::SHOOT);
        }
    }

    protected function getDrops(int $looting) : array{
        $count = self::lootCount(0, 15);
        return $count > 0 ? [new Item(ItemIds::SNOWBALL, $count)] : [];
    }
}
