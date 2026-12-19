<?php

declare(strict_types=1);

namespace raspberry\entity\object;

use raspberry\Server;

use raspberry\block\BlockCollision;
use raspberry\block\BlockIds;
use raspberry\block\BlockProperties;
use raspberry\block\entity\Campfire;

use raspberry\entity\Entity;
use raspberry\entity\EntityIds;
use raspberry\entity\Living;
use raspberry\entity\Mob;
use raspberry\entity\damage\DamageSource;
use raspberry\entity\effect\Effect;
use raspberry\entity\effect\EffectInstance;
use raspberry\entity\projectile\Projectile;

use raspberry\event\block\BlockFadeEvent;

use raspberry\item\Item;
use raspberry\item\ItemIds;
use raspberry\item\Potion;

use raspberry\math\Vector3;

use raspberry\network\mcpe\protocol\LevelEventPacket;
use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\types\LevelEvent;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use raspberry\player\GameMode;
use raspberry\player\Player;

use raspberry\world\Chunk;
use raspberry\world\GameRules;
use raspberry\world\World;
use raspberry\world\liquid\LiquidEngine;

use function ceil;
use function max;

class ThrownPotion extends Entity{

    public const float VELOCITY = 0.5;
    public const float ANGLE_OFFSET = -20.0;
    public const float GRAVITY = 0.05;
    public const float DRAG = 0.01;

    /** how far a splash reaches */
    public const float SPLASH_RADIUS = 4.0;

    private const int MAX_AGE = 1200;
    private const int VOID_DEPTH = 64;

    /** the thrower is not hit by its own potion right as it leaves the hand */
    private const int OWNER_SAFE_TICKS = 5;

    private const float STEP = 0.25;
    private const float HIT_MARGIN = 0.05;
    private const float WATER_INERTIA = 0.6;

    private Item $potion;

    private Vector3 $motion;

    private ?Living $owner;

    private int $age = 0;

    private bool $viewersUpdated = false;

    public function __construct(World $world, Vector3 $position, Item $potion, Vector3 $motion, ?Living $owner, bool $spawn = true){
        $this->potion = (clone $potion)->setCount(1);
        $this->motion = $motion;
        $this->owner = $owner;

        parent::__construct($world, $position, $spawn);
    }

    public function getNetworkTypeId() : string{
        return $this->isLingering() ? EntityIds::LINGERING_POTION : EntityIds::SPLASH_POTION;
    }

    public function isLingering() : bool{
        return $this->potion->getId() === ItemIds::LINGERING_POTION;
    }

    public function getPotionMeta() : int{
        return $this->potion->getMeta();
    }

    public function getMotion() : Vector3{
        return $this->motion;
    }

    public function setMotion(Vector3 $motion) : void{
        $this->motion = $motion;
    }

    public function getOwner() : ?Living{
        return $this->owner;
    }

    public function tick(int $currentTick) : void{
        if($this->closed){
            return;
        }

        if(++$this->age >= self::MAX_AGE || $this->position->y < $this->world->getMinY() - self::VOID_DEPTH){
            $this->close();
            return;
        }

        if(!$this->world->isChunkLoaded($this->position->getChunkX(), $this->position->getChunkZ())){
            return;
        }

        if(!$this->viewersUpdated){
            $this->viewersUpdated = true;
            $this->updateViewers();
        }

        // Check the full flight path for impacts between ticks.
        $previous = $this->position;
        $length = $this->motion->length();
        $steps = (int) max(1, ceil($length / self::STEP));

        for($step = 1; $step <= $steps; ++$step){
            $point = $this->position->add($this->motion->x * $step / $steps, $this->motion->y * $step / $steps, $this->motion->z * $step / $steps);
            $hit = $this->getLivingAt($point);
            [$x, $y, $z] = [$point->getFloorX(), $point->getFloorY(), $point->getFloorZ()];

            if($hit !== null){
                $this->move($point, $this->yaw, $this->pitch);
                $this->splash($hit);
                return;
            }

            if($this->isBlockedAt($x, $y, $z)){
                if($this->world->getBlock($x, $y, $z)->getName() === BlockIds::TARGET){
                    $this->world->getRedstoneUpdater()->hitTarget($x, $y, $z, $previous, $point, false);
                }

                $at = Projectile::getEntryPoint($x, $y, $z, $point, $this->motion);
                $this->move($at, $this->yaw, $this->pitch);
                $this->splash(null, [$x, $y, $z]);
                return;
            }

            $previous = $point;
        }

        $this->move($this->position->add($this->motion->x, $this->motion->y, $this->motion->z), $this->yaw, $this->pitch);
        $at = $this->position;
        $drag = $at->y >= Chunk::MIN_Y && $at->y < Chunk::MAX_Y + 1 && $this->world->isChunkLoaded($at->getChunkX(), $at->getChunkZ()) &&
            LiquidEngine::isWater($this->world->getBlock($at->getFloorX(), $at->getFloorY(), $at->getFloorZ())) ? self::WATER_INERTIA : 1 - self::DRAG;
        $this->motion = new Vector3($this->motion->x * $drag, $this->motion->y * $drag - self::GRAVITY, $this->motion->z * $drag);
    }

    /**
     * Water douses the impact cell and its four horizontal neighbors. A campfire must be hit directly.
     *
     * @param array{int, int, int}|null $block
     */
    private function douseBlocks(?array $block) : void{
        if($block !== null){
            $campfire = $this->world->getBlockEntity(...$block);

            if($campfire instanceof Campfire){
                $campfire->extinguish($this->world);
            }else{
                [$bx, $by, $bz] = $block;
                $state = $this->world->getBlock($bx, $by, $bz);

                if(Campfire::isCampfire($state->getName()) && $state->getProperty(BlockProperties::EXTINGUISHED) === false){
                    BlockFadeEvent::set($this->world, $bx, $by, $bz, $state->withProperty(BlockProperties::EXTINGUISHED, true));
                }
            }
        }

        [$x, $y, $z] = [$this->position->getFloorX(), $this->position->getFloorY(), $this->position->getFloorZ()];

        if($y < Chunk::MIN_Y || $y > Chunk::MAX_Y){
            return;
        }

        $air = Server::getInstance()->getBlockStateRegistry()->getDefaultState(BlockIds::AIR);

        foreach([[$x, $z], [$x - 1, $z], [$x + 1, $z], [$x, $z - 1], [$x, $z + 1]] as [$bx, $bz]){
            if(!$this->world->isChunkLoaded($bx >> 4, $bz >> 4)){
                continue;
            }

            $id = $this->world->getBlock($bx, $y, $bz)->getName();
            if($id === BlockIds::FIRE || $id === BlockIds::SOUL_FIRE){
                BlockFadeEvent::set($this->world, $bx, $y, $bz, $air);
            }
        }
    }

    private function isBlockedAt(int $x, int $y, int $z) : bool{
        return $y >= Chunk::MIN_Y && $y <= Chunk::MAX_Y && $this->world->isChunkLoaded($x >> 4, $z >> 4) && BlockCollision::isSolid($this->world->getBlock($x, $y, $z));
    }

    private function getLivingAt(Vector3 $point) : ?Living{
        foreach($this->world->getEntities() as $entity){
            if(!$entity instanceof Living || ($entity === $this->owner && $this->age <= self::OWNER_SAFE_TICKS) || !self::canAffect($entity)){
                continue;
            }

            if($entity->distanceToBox($point) <= self::HIT_MARGIN){
                return $entity;
            }
        }

        return null;
    }

    /**
     * @internal
     */
    public static function canAffect(Living $entity) : bool{
        return !$entity->isClosed() && $entity->isAlive() &&
            (!$entity instanceof Player || ($entity->isSpawned() && $entity->getGameMode() !== GameMode::SPECTATOR));
    }

    /**
     * @internal
     */
    public static function canApplyEffect(Effect $effect, Living $target, ?Living $owner) : bool{
        if(!$effect->isBad() || !$target instanceof Player || !$owner instanceof Player || $target === $owner){
            return true;
        }

        return $target->getWorld()->getGameRules()->getBool(GameRules::PVP) && $target->getNetworkSession()->getServer()->isPvpEnabled();
    }

    /**
     * @param array{int, int, int}|null $block
     */
    private function splash(?Living $direct, ?array $block = null) : void{
        $position = $this->position;
        $meta = $this->getPotionMeta();

        $this->world->broadcastPacket($position->getFloorX(), $position->getFloorZ(), LevelEventPacket::create(LevelEvent::PARTICLES_POTION_SPLASH, $position->x, $position->y, $position->z, Potion::getColor($meta)));
        $this->world->broadcastPacket($position->getFloorX(), $position->getFloorZ(), LevelSoundEventPacket::create(LevelSoundEvent::GLASS, $position->x, $position->y, $position->z));

        if($meta === 0){
            $this->douseBlocks($block);
        }

        if($meta === 0 || !$this->isLingering()){
            $this->splashEntities($meta, $direct);
        }

        if($this->isLingering()){
            $center = new Vector3($position->getFloorX() + 0.5, $position->getFloorY() + 0.5, $position->getFloorZ() + 0.5);
            new AreaEffectCloud($this->world, $center, $meta, $this->owner);
        }

        $this->close();
    }

    private function splashEntities(int $meta, ?Living $direct) : void{
        $effects = Potion::getEffects($meta);

        if($meta !== 0 && $effects === []){
            return;
        }

        foreach($this->world->getEntities() as $entity){
            if(!$entity instanceof Living || !self::canAffect($entity)){
                continue;
            }

            $position = $entity->getPosition();
            if($position->y + $entity->getHeight() < $this->position->y - 2 || $position->y > $this->position->y + 2){
                continue;
            }

            $distance = $entity->distanceToBox($this->position);
            if($distance >= self::SPLASH_RADIUS){
                continue;
            }

            if($meta === 0){
                $entity->extinguish();

                if($entity instanceof Mob && self::isSensitiveToWater($entity->getNetworkTypeId())){
                    $entity->damage(new DamageSource(DamageSource::CAUSE_DROWNING, 1.0));
                }
                continue;
            }

            $potency = $entity === $direct ? 1.0 : 1.0 - $distance / self::SPLASH_RADIUS;

            foreach($effects as $effect){
                $type = $effect->getEffect();
                if(!self::canApplyEffect($type, $entity, $this->owner)){
                    continue;
                }

                if($type->isInstant()){
                    $entity->getEffects()->add($effect, false, $potency, $this->owner);
                }elseif(($duration = (int) ($effect->getDuration() * $potency + 0.5)) > 20){
                    $entity->getEffects()->add(new EffectInstance($type, $duration, $effect->getAmplifier()));
                }
            }
        }
    }

    private static function isSensitiveToWater(string $id) : bool{
        return match($id){
            EntityIds::BLAZE, EntityIds::ENDERMAN, EntityIds::SNOW_GOLEM, EntityIds::STRIDER => true,
            default => false
        };
    }
}