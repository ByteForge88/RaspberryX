<?php

declare(strict_types=1);

namespace raspberry\entity\projectile;

use raspberry\entity\EntityIds;
use raspberry\entity\Living;
use raspberry\entity\damage\DamageSource;
use raspberry\entity\monster\Ghast;

use raspberry\event\entity\ExplosionPrimeEvent;

use raspberry\math\Vector3;

use raspberry\network\mcpe\protocol\SetActorDataPacket;
use raspberry\network\mcpe\protocol\SetActorMotionPacket;
use raspberry\network\mcpe\protocol\types\EntityMetadata;

use raspberry\player\Player;

use raspberry\world\Explosion;
use raspberry\world\GameRules;

class GhastFireball extends Projectile{

    public const float LAUNCH_SPEED = 1.6;

    private const float DEFLECT_SPEED = 1.0;
    private const float IMPACT_DAMAGE = 6.0;
    private const float RETURN_DAMAGE = 1000.0;
    private const float BLAST_RADIUS = 1.0;

    private ?Vector3 $impact = null;

    public function getNetworkTypeId() : string{
        return EntityIds::FIREBALL;
    }

    public function getWidth() : float{
        return 1.0;
    }

    public function getHeight() : float{
        return 1.0;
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
        $metadata->setFlag(EntityMetadata::FLAG_IGNITED, $this->impact !== null);
        $metadata->setInt(EntityMetadata::KEY_FUSE_TIME, $this->impact !== null ? 0 : -1);
        return $metadata;
    }

    public function deflect(Player $player) : bool{
        if($this->closed || $this->impact !== null || $player->isDead() || !$player->getGameMode()->allowsInteraction() || $player->getWorld() !== $this->world){
            return false;
        }

        $this->setOwner($player);
        $motion = self::aimFromRotation($player->getYaw(), $player->getPitch(), self::DEFLECT_SPEED, 0.0);
        $this->setMotion($motion);

        $this->broadcastMetadata();
        $movement = SetActorMotionPacket::create($this->id, $motion->x, $motion->y, $motion->z, 0);
        foreach($this->viewers as $viewer){
            $viewer->getNetworkSession()->sendDataPacket($movement);
        }

        return true;
    }

    public function tick(int $currentTick) : void{
        if($this->closed){
            return;
        }

        if($this->impact === null){
            parent::tick($currentTick);
            return;
        }

        $event = new ExplosionPrimeEvent($this, self::BLAST_RADIUS);
        $event->call();

        if(!$event->isCancelled() && !$this->closed){
            $griefing = $this->world->getGameRules()->getBool(GameRules::MOB_GRIEFING);
            $explosion = new Explosion($this->world, $this->impact, $event->getRadius(), $this);
            $explosion->setBlockBreaking($event->isBlockBreaking() && $griefing);
            $explosion->setCausesFire($griefing);
            $explosion->explode();
        }

        $this->close();
    }

    protected function onHitEntity(Living $target, Vector3 $point) : void{
        $owner = $this->getOwner();
        if(!($target instanceof Player && $owner instanceof Player && $target !== $owner &&
            (!$this->world->getGameRules()->getBool(GameRules::PVP) || !$owner->getNetworkSession()->getServer()->isPvpEnabled()))){
            $damage = $owner instanceof Player && $target instanceof Ghast ? self::RETURN_DAMAGE : self::IMPACT_DAMAGE;
            $target->damage(new DamageSource(DamageSource::CAUSE_PROJECTILE, $damage, $owner ?? $this));
        }
        $this->prime($point);
    }

    protected function onHitBlock(int $x, int $y, int $z, Vector3 $point) : void{
        $this->prime(self::getEntryPoint($x, $y, $z, $point, $this->motion));
    }

    private function prime(Vector3 $impact) : void{
        $this->impact = $impact;
        $this->broadcastMetadata();
    }

    private function broadcastMetadata() : void{
        $packet = SetActorDataPacket::create($this->id, $this->createMetadata(), $this->world->getCurrentTick());
        foreach($this->viewers as $viewer){
            $viewer->getNetworkSession()->sendDataPacket($packet);
        }
    }
}