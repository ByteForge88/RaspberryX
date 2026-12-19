<?php

declare(strict_types=1);

namespace raspberry\entity\projectile;

use raspberry\entity\EntityIds;
use raspberry\entity\Living;
use raspberry\entity\damage\DamageSource;
use raspberry\entity\monster\Endermite;

use raspberry\math\Vector3;

use raspberry\network\mcpe\protocol\LevelEventPacket;
use raspberry\network\mcpe\protocol\types\LevelEvent;

use raspberry\player\Player;

use raspberry\world\GameRules;
use raspberry\world\World;

use function mt_rand;

class EnderPearl extends Throwable{

    private const float GRAVITY = 0.025;

    private const float TELEPORT_DAMAGE = 5.0;

    private const int ENDERMITE_CHANCE = 20;

    private Vector3 $flightStart;

    public function getNetworkTypeId() : string{
        return EntityIds::ENDER_PEARL;
    }

    protected function getGravity() : float{
        return self::GRAVITY;
    }

    protected function getDrag() : float{
        return 1.0;
    }

    protected function fly() : void{
        $this->flightStart = $this->position;
        parent::fly();
    }

    protected function onHitEntity(Living $target, Vector3 $point) : void{
        $this->applyEntityImpact($target);
        $this->land($point);
    }

    protected function onHitBlock(int $x, int $y, int $z, Vector3 $point) : void{
        $dx = match(true){
            $point->x < $x => -0.2,
            $point->x > $x + 1 => 0.2,
            default => 0.0
        };
        $dz = match(true){
            $point->z < $z => -0.2,
            $point->z > $z + 1 => 0.2,
            default => 0.0
        };
        $mite = $dx !== 0.0 || $dz !== 0.0 ? new Vector3($point->x + $dx, $y + 1, $point->z + $dz) : $point;
        $this->land($point, $mite);
    }

    private function land(Vector3 $at, ?Vector3 $mite = null) : void{
        $this->world->broadcastPacket($at->getFloorX(), $at->getFloorZ(), LevelEventPacket::create(LevelEvent::PARTICLES_TELEPORT, $at->x, $at->y, $at->z));
        $owner = $this->getOwner();

        if($owner instanceof Player && $owner->isSpawned() && !$owner->isDead() && $owner->getWorld() === $this->world){
            $from = $owner->getPosition();
            $fromEyes = $owner->getEyePosition();
            $owner->teleport($this->flightStart);

            if(!$owner->isClosed() && ($owner->getWorld() !== $this->world || !$owner->getPosition()->equals($from))){
                $destination = $owner->getWorld();
                self::playTeleportSound($this->world, $fromEyes);
                self::playTeleportSound($destination, $owner->getEyePosition());

                if($destination->getGameRules()->getBool(GameRules::FALL_DAMAGE)){
                    $owner->damage(new DamageSource(DamageSource::CAUSE_FALL, self::TELEPORT_DAMAGE));
                }
            }
        }

        if($this->world->getGameRules()->getBool(GameRules::DO_MOB_SPAWNING) && mt_rand(0, self::ENDERMITE_CHANCE - 1) === 0){
            new Endermite($this->world, $mite ?? $at);
        }

        $this->close();
    }

    private static function playTeleportSound(World $world, Vector3 $at) : void{
        $world->broadcastPacket($at->getFloorX(), $at->getFloorZ(), LevelEventPacket::create(LevelEvent::SOUND_TELEPORT_ENDER_PEARL, $at->x, $at->y, $at->z));
    }
}