<?php

declare(strict_types=1);

namespace raspberry\entity\projectile;

use raspberry\entity\Entity;
use raspberry\entity\EntityIds;
use raspberry\entity\Living;
use raspberry\entity\damage\DamageSource;
use raspberry\entity\object\BlockPhysics;

use raspberry\item\Item;

use raspberry\math\Facing;
use raspberry\math\Vector3;

use raspberry\nbt\NbtException;
use raspberry\nbt\tag\CompoundTag;
use raspberry\nbt\tag\ListTag;
use raspberry\nbt\tag\Tag;

use raspberry\network\mcpe\protocol\ActorEventPacket;
use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\SetActorMotionPacket;
use raspberry\network\mcpe\protocol\types\EntityMetadata;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use raspberry\player\Player;

use raspberry\world\World;

use function ceil;
use function max;
use function min;
use function mt_rand;
use function sqrt;

final class FireworkRocket extends Entity{
    use BlockPhysics;

    public const float SIZE = 0.25;

    private const float DAMAGE_RADIUS = 5.0;

    private int $age = 0;

    private int $lifetime;

    private Vector3 $direction;

    private CompoundTag $fireworks;

    private int $stars;

    private ?Player $shooter;

    private bool $attached;

    private bool $crossbow;

    public function __construct(World $world, Vector3 $position, ?Player $shooter, Item $item, float $yaw, float $pitch, bool $spawn = true, bool $attached = false, bool $crossbow = true){
        $this->shooter = $shooter;
        $this->attached = $attached && $shooter !== null;
        $this->crossbow = $crossbow;

        $this->direction = Projectile::aimFromRotation($yaw, $pitch, 1.0, 0.0);
        $this->motion = $this->attached ? Vector3::zero() : Projectile::aimFromRotation($yaw, $pitch, 0.03, 3.0);

        try{
            $tag = $item->getExtraTags()->getCompoundTag("Fireworks");
            $flight = max(1, min(3, $tag?->getByte("Flight", 1) ?? 1));
            $explosions = $tag?->getListTag("Explosions") ?? new ListTag([], Tag::TAG_COMPOUND);

            if($explosions->getTagType() !== Tag::TAG_COMPOUND){
                $explosions = new ListTag([], Tag::TAG_COMPOUND);
            }
        }catch(NbtException){
            $flight = 1;
            $explosions = new ListTag([], Tag::TAG_COMPOUND);
        }

        $this->fireworks = (new CompoundTag())->setTag("Fireworks", (new CompoundTag())->setByte("Flight", $flight)->setTag("Explosions", $explosions));
        $this->stars = min(7, $explosions->count());
        $this->lifetime = 10 * ($flight + 1) + mt_rand(0, 5) + mt_rand(0, 6);
        parent::__construct($world, $position, $spawn);
        $this->setRotation(-$yaw, -$pitch);
    }

    public static function fromDispenser(World $world, Vector3 $center, Item $item, int $facing) : self{
        [$dx, $dy, $dz] = Facing::offset($facing);
        $yaw = match($facing){
            Facing::NORTH => 180.0,
            Facing::WEST => 90.0,
            Facing::EAST => -90.0,
            default => 0.0
        };
        $position = $center->add($dx * 0.375, $dy > 0 ? 0.25 : $dy * 0.5, $dz * 0.375);
        $rocket = new self($world, $position, null, $item, $yaw, -90.0 * $dy, spawn: false, crossbow: false);
        [$x, $y, $z] = $rocket->collide($dx * self::SIZE, $dy * self::SIZE, $dz * self::SIZE, useSlabCollision: true);
        $rocket->setPosition($position->add($x, $y, $z));
        return $rocket;
    }

    public function getNetworkTypeId() : string{
        return EntityIds::FIREWORKS_ROCKET;
    }

    public function getOwner() : ?Player{
        return $this->shooter;
    }

    public function getLifetime() : int{
        return $this->lifetime;
    }

    public function getWidth() : float{
        return self::SIZE;
    }

    public function getHeight() : float{
        return self::SIZE;
    }

    public function createMetadata() : EntityMetadata{
        $metadata = new EntityMetadata();
        $metadata->setFlag(EntityMetadata::FLAG_HAS_COLLISION);
        $metadata->setFlag(EntityMetadata::FLAG_HAS_GRAVITY);
        $metadata->setLong(EntityMetadata::KEY_FLAGS_TWO, 0);
        $metadata->setFloat(EntityMetadata::KEY_SCALE, 1.0);
        $metadata->setFloat(EntityMetadata::KEY_WIDTH, $this->getWidth());
        $metadata->setFloat(EntityMetadata::KEY_HEIGHT, $this->getHeight());
        $metadata->setCompoundTag(EntityMetadata::KEY_DISPLAY_FIREWORK, $this->fireworks);
        if($this->attached){
            $metadata->setLong(EntityMetadata::KEY_CUSTOM_DISPLAY, $this->shooter->getId());
        }else{
            $metadata->setVector3(EntityMetadata::KEY_FIREWORK_DIRECTION, $this->direction->x, $this->direction->y, $this->direction->z);
        }
        return $metadata;
    }

    public function tick(int $currentTick) : void{
        if($this->closed){
            return;
        }

        if($this->attached){
            $owner = $this->shooter;

            if($owner === null || $owner->isClosed() || $owner->isDead() || $owner->getWorld() !== $this->world){
                $this->close();
                return;
            }

            $this->move($owner->getPosition(), -$owner->getYaw(), -$owner->getPitch());
        }

        if(++$this->age > $this->lifetime){
            $this->burst();
            return;
        }

        if(!$this->world->isChunkLoaded($this->position->getChunkX(), $this->position->getChunkZ())){
            return;
        }

        if($this->age === 1 || $currentTick % 20 === 0){
            $this->updateViewers();
        }

        if($this->attached){
            return;
        }

        $direction = $this->direction;
        $dx = $this->motion->x * 1.05 + $direction->x * 0.03;
        $dy = $this->motion->y * 1.05 + $direction->y * 0.03;
        $dz = $this->motion->z * 1.05 + $direction->z * 0.03;
        [$x, $y, $z] = $this->collide($dx, $dy, $dz, useSlabCollision: true);

        // Bedrock adds two small forward impulses at the start of a crossbow launch.
        $boost = $this->crossbow ? match($this->age){
            2 => 0.04,
            3 => 0.0575,
            default => 0.0
        } : 0.0;

        $this->motion = new Vector3($x === $dx ? $x + $direction->x * $boost : 0.0,
            $y === $dy ? $y + $direction->y * $boost : 0.0, $z === $dz ? $z + $direction->z * $boost : 0.0);
        $this->move($this->position->add($x, $y, $z), $this->yaw, $this->pitch);

        if(!$this->crossbow && $this->age === 1){
            $at = $this->position;
            $this->world->broadcastPacket($at->getFloorX(), $at->getFloorZ(), LevelSoundEventPacket::create(LevelSoundEvent::LAUNCH, $at->x, $at->y, $at->z));
        }

        if($x !== $dx || $y !== $dy || $z !== $dz){
            $packet = SetActorMotionPacket::create($this->id, $this->motion->x, $this->motion->y, $this->motion->z, 0);

            foreach($this->viewers as $viewer){
                $viewer->getNetworkSession()->sendDataPacket($packet);
            }
        }
    }

    private function burst() : void{
        $packet = ActorEventPacket::create($this->id, ActorEventPacket::FIREWORKS_EXPLODE);

        foreach($this->getViewers() as $viewer){
            $viewer->getNetworkSession()->sendDataPacket($packet);
        }

        if($this->stars > 0){
            foreach($this->world->getEntities() as $entity){
                if(!$entity instanceof Living || $entity->isClosed() || ($entity instanceof Player && (!$entity->isSpawned() ||
                    ($this->shooter !== null && $entity !== $this->shooter && !$this->shooter->getNetworkSession()->getServer()->isPvpEnabled())))){
                    continue;
                }

                $position = $entity->getPosition();
                $distance = $this->position->distance($position);

                if($distance < self::DAMAGE_RADIUS && $this->hasClearPath($position->add(0, $entity->getHeight() / 2, 0))){
                    $damage = (5 + 2 * $this->stars) * sqrt(1 - $distance / self::DAMAGE_RADIUS);
                    $entity->damage(new DamageSource(DamageSource::CAUSE_ENTITY_EXPLOSION, $damage, $this->shooter));
                }
            }
        }

        $this->close();
    }

    private function hasClearPath(Vector3 $target) : bool{
        $from = $this->position;
        $steps = (int) ceil($from->distance($target) * 4);

        for($i = 1; $i < $steps; ++$i){
            $fraction = $i / $steps;
            $point = $from->add(($target->x - $from->x) * $fraction, ($target->y - $from->y) * $fraction, ($target->z - $from->z) * $fraction);

            if($this->isSolidAt($point->getFloorX(), $point->getFloorY(), $point->getFloorZ())){
                return false;
            }
        }

        return true;
    }
}