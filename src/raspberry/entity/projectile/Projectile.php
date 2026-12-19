<?php

declare(strict_types=1);

namespace raspberry\entity\projectile;

use raspberry\block\BlockControls;
use raspberry\block\BlockIds;
use raspberry\block\BlockSupport;
use raspberry\block\Bells;
use raspberry\block\BlockCollision;
use raspberry\block\BlockProperties;
use raspberry\block\BlockState;

use raspberry\entity\Entity;
use raspberry\entity\Human;
use raspberry\entity\Living;
use raspberry\entity\object\Cushion;

use raspberry\item\Item;
use raspberry\item\ItemIds;

use raspberry\math\Facing;
use raspberry\math\Vector3;

use raspberry\network\mcpe\protocol\SetActorDataPacket;
use raspberry\network\mcpe\protocol\SetActorMotionPacket;
use raspberry\network\mcpe\protocol\types\EntityMetadata;

use raspberry\player\GameMode;
use raspberry\player\Player;

use raspberry\world\Chunk;
use raspberry\world\GameRules;
use raspberry\world\World;

use function abs;
use function atan2;
use function ceil;
use function cos;
use function deg2rad;
use function floor;
use function max;
use function mt_getrandmax;
use function mt_rand;
use function rad2deg;
use function sin;
use function sqrt;
use function str_ends_with;

/**
 * Something thrown or shot: it flies with gravity and drag and hits the first living thing or
 * solid block in its way.
 */
abstract class Projectile extends Entity{

    private const int MAX_AGE = 1200;
    private const int VOID_DEPTH = 64;
    private const int VIEWER_UPDATE_TICKS = 20;

    /** the shooter is not hit by its own shot right as it leaves */
    private const int OWNER_SAFE_TICKS = 5;

    /** how much bigger than a target's box a hit counts */
    private const float HIT_MARGIN = 0.3;

    private const float STEP = 0.25;
    private const float SURFACE_GAP = 0.001;
    private const float DECORATED_POT_INSET = 1 / 16;

    protected Vector3 $motion;

    protected ?Entity $owner;

    protected int $age = 0;

    /** @var array{int, int, int}|null */
    protected ?array $stuckIn = null;

    private bool $viewersUpdated = false;

    private int $ownerSafeUntil = self::OWNER_SAFE_TICKS;

    public function __construct(World $world, Vector3 $position, Vector3 $motion, ?Entity $owner, bool $spawn = true){
        $this->motion = $motion;
        $this->owner = $owner;

        parent::__construct($world, $position, $spawn);

        $this->updateRotation();
    }

    abstract protected function getGravity() : float;

    abstract protected function onHitEntity(Living $target, Vector3 $point) : void;

    abstract protected function onHitBlock(int $x, int $y, int $z, Vector3 $point) : void;

    protected function hitsEntities() : bool{
        return true;
    }

    protected function hasPierced(Living $target) : bool{
        return false;
    }

    /** how much speed it keeps each tick */
    protected function getDrag() : float{
        return $this->isInWater() ? 0.8 : 0.99;
    }

    public function getWidth() : float{
        return 0.25;
    }

    public function getHeight() : float{
        return 0.25;
    }

    /** @return array{int, int, int}|null */
    public function getEmbeddedBlock() : ?array{
        return $this->stuckIn;
    }

    public function getMotion() : Vector3{
        return $this->motion;
    }

    public function setMotion(Vector3 $motion) : void{
        $this->motion = $motion;
        $this->updateRotation();
    }

    protected function setOwner(?Entity $owner) : void{
        $this->owner = $owner;
        $this->ownerSafeUntil = $this->age + self::OWNER_SAFE_TICKS;
    }

    public function getOwner() : ?Entity{
        return $this->owner !== null && !$this->owner->isClosed() ? $this->owner : null;
    }

    protected function redirectFrom(Player $player, float $speed) : void{
        $motion = self::aimFromRotation($player->getYaw(), $player->getPitch(), $speed, 0.0);
        $this->setOwner($player);
        $this->setMotion($motion);
        $this->broadcastMetadata();

        $packet = SetActorMotionPacket::create($this->id, $motion->x, $motion->y, $motion->z, 0);

        foreach($this->viewers as $viewer){
            $viewer->getNetworkSession()->sendDataPacket($packet);
        }
    }

    protected function broadcastMetadata() : void{
        $packet = SetActorDataPacket::create($this->id, $this->createMetadata(), $this->world->getCurrentTick());

        foreach($this->viewers as $viewer){
            $viewer->getNetworkSession()->sendDataPacket($packet);
        }
    }

    /**
     * A motion toward x y z at $velocity, spread a little by $inaccuracy the way Java aims.
     */
    public static function aim(float $x, float $y, float $z, float $velocity, float $inaccuracy) : Vector3{
        $length = sqrt($x * $x + $y * $y + $z * $z);

        if($length < 1.0e-7){
            return new Vector3(0.0, 0.0, 0.0);
        }

        $spread = fn() : float => (mt_rand() / mt_getrandmax() - mt_rand() / mt_getrandmax()) * 0.0172275 * $inaccuracy;

        return new Vector3(
            ($x / $length + $spread()) * $velocity,
            ($y / $length + $spread()) * $velocity,
            ($z / $length + $spread()) * $velocity
        );
    }

    /**
     * A motion where yaw and pitch look, for something thrown or shot by a player.
     */
    public static function aimFromRotation(float $yaw, float $pitch, float $velocity, float $inaccuracy) : Vector3{
        $yaw = deg2rad($yaw);
        $pitch = deg2rad($pitch);
        return self::aim(-sin($yaw) * cos($pitch), -sin($pitch), cos($yaw) * cos($pitch), $velocity, $inaccuracy);
    }

    /**
     * Where a path that moves by $motion each tick came into the block at x y z, a hair outside it.
     */
    public static function getEntryPoint(int $x, int $y, int $z, Vector3 $point, Vector3 $motion) : Vector3{
        return self::getBoxEntryPoint($x, $y, $y + 1, $z, $point, $motion);
    }

    protected static function getBoxEntryPoint(int $x, float $bottom, float $top, int $z, Vector3 $point, Vector3 $motion) : Vector3{
        return self::getBoxContact($x, $bottom, $top, $z, $point, $motion, 0.0, 0.0);
    }

    private static function getBoxContact(int $x, float $bottom, float $top, int $z, Vector3 $point, Vector3 $motion, float $inset, float $faceOffset) : Vector3{
        $back = null;
        $face = Facing::DOWN;

        foreach([
            [$point->x, $motion->x, $x + $inset, $x + 1 - $inset, Facing::WEST],
            [$point->y, $motion->y, $bottom, $top, Facing::DOWN],
            [$point->z, $motion->z, $z + $inset, $z + 1 - $inset, Facing::NORTH]
        ] as [$at, $speed, $min, $max, $nearFace]){
            if(abs($speed) < 1.0e-7){
                continue;
            }

            $out = ($at - ($speed > 0.0 ? $min : $max)) / $speed;

            if($back === null || $out < $back){
                $back = $out;
                $face = $speed > 0.0 ? $nearFace : Facing::opposite($nearFace);
            }
        }

        if($back === null){
            return $point;
        }

        if($faceOffset === 0.0){
            $back += self::SURFACE_GAP / $motion->length();
        }

        [$dx, $dy, $dz] = Facing::offset($face);
        return $point->add(-$motion->x * $back + $dx * $faceOffset, -$motion->y * $back + $dy * $faceOffset, -$motion->z * $back + $dz * $faceOffset);
    }

    /** @return array<string, string|int|float|bool> */
    public function getSyncedProperties() : array{
        return [];
    }

    public function createMetadata() : EntityMetadata{
        $metadata = new EntityMetadata();
        $metadata->setLong(EntityMetadata::KEY_FLAGS_TWO, 0);
        $metadata->setFlag(EntityMetadata::FLAG_HAS_GRAVITY);
        $metadata->setFlag(EntityMetadata::FLAG_HAS_COLLISION);
        $metadata->setFloat(EntityMetadata::KEY_SCALE, 1.0);
        $metadata->setFloat(EntityMetadata::KEY_WIDTH, $this->getWidth());
        $metadata->setFloat(EntityMetadata::KEY_HEIGHT, $this->getHeight());
        $metadata->setLong(EntityMetadata::KEY_OWNER, $this->getOwner()?->getId() ?? -1);
        return $metadata;
    }

    protected function getMaxAge() : int{
        return self::MAX_AGE;
    }

    public function tick(int $currentTick) : void{
        if($this->closed){
            return;
        }

        if(++$this->age >= $this->getMaxAge() || $this->position->y < $this->world->getMinY() - self::VOID_DEPTH){
            $this->close();
            return;
        }

        if(!$this->world->isChunkLoaded($this->position->getChunkX(), $this->position->getChunkZ())){
            return;
        }

        if(!$this->viewersUpdated || $currentTick % self::VIEWER_UPDATE_TICKS === 0){
            $this->viewersUpdated = true;
            $this->updateViewers();
        }

        $this->fly();
    }

    /**
     * Steps along this tick's path, so a fast shot does not go through a wall or a mob.
     */
    protected function fly() : void{
        $from = $this->position;
        $previous = $from;
        $steps = (int) max(1, ceil($this->motion->length() / self::STEP));

        for($step = 1; $step <= $steps; ++$step){
            $point = $from->add($this->motion->x * $step / $steps, $this->motion->y * $step / $steps, $this->motion->z * $step / $steps);
            $segmentStart = $previous;
            $previous = $point;
            $target = $this->hitsEntities() ? $this->getTargetAt($point) : null;

            if($target instanceof Cushion){
                $owner = $this->getOwner();
                $target->hurt(0.0, $owner instanceof Player ? $owner : null);
            }elseif($target !== null){
                $this->move($point, $this->yaw, $this->pitch);
                $this->onHitEntity($target, $point);

                if($this->closed || !$this->hasPierced($target)){
                    return;
                }
            }

            [$bx, $by, $bz] = [(int) floor($point->x), (int) floor($point->y), (int) floor($point->z)];

            if(($this instanceof Arrow || $this instanceof ThrownTrident) && $this->hitButton($segmentStart, $point)){
                return;
            }

            if($this->isSolidAt($bx, $by, $bz)){
                $block = $this->world->getBlock($bx, $by, $bz);
                $impact = $this->getBlockImpact($block, $bx, $by, $bz, $point);

                if($impact === null){
                    continue;
                }

                $hit = $block->getName();

                $drops = match($hit){
                    BlockIds::DECORATED_POT => [new Item(ItemIds::BRICK, 4)],
                    BlockIds::CHORUS_FLOWER => $this instanceof Arrow || $this instanceof Throwable ||
                        $this instanceof ThrownTrident || $this instanceof SmallFireball ? [new Item($hit)] : null,
                    BlockIds::POINTED_DRIPSTONE, BlockIds::SULFUR_SPIKE => $this instanceof ThrownTrident ? [new Item($hit)] : null,
                    default => null
                };

                if($drops !== null && $this->world->getGameRules()->getBool(GameRules::PROJECTILES_CAN_BREAK_BLOCKS)){
                    BlockSupport::popOff($this->world, $bx, $by, $bz, $block, dropOverride: $drops);

                    if($this instanceof ThrownTrident && !$this->isSolidAt($bx, $by, $bz)){
                        continue;
                    }
                }

                if($hit === BlockIds::TARGET){
                    $this->world->getRedstoneUpdater()->hitTarget($bx, $by, $bz, $segmentStart, $point, $this instanceof Arrow || $this instanceof ThrownTrident);
                }elseif($hit === BlockIds::BELL){
                    $face = abs($this->motion->x) > abs($this->motion->z) ? ($this->motion->x > 0 ? Facing::WEST : Facing::EAST) : ($this->motion->z > 0 ? Facing::NORTH : Facing::SOUTH);
                    Bells::ring($this->world, $bx, $by, $bz, $face);
                }

                $this->onHitBlock($bx, $by, $bz, $impact);
                return;
            }
        }

        $drag = $this->getDrag();
        $this->move($from->add($this->motion->x, $this->motion->y, $this->motion->z), $this->yaw, $this->pitch);
        $this->motion = new Vector3($this->motion->x * $drag, $this->motion->y * $drag - $this->getGravity(), $this->motion->z * $drag);
        $this->updateRotation();
    }

    private function hitButton(Vector3 $from, Vector3 $to) : bool{
        $start = [$from->getFloorX(), $from->getFloorY(), $from->getFloorZ()];
        $end = [$to->getFloorX(), $to->getFloorY(), $to->getFloorZ()];

        foreach($start === $end ? [$start] : [$start, $end] as [$x, $y, $z]){
            if(!$this->world->isChunkLoaded($x >> 4, $z >> 4)){
                continue;
            }

            $block = $this->world->getBlock($x, $y, $z);
            $impact = BlockControls::getButtonImpact($block, $x, $y, $z, $from, $to);

            if($impact !== null){
                $this->onHitBlock($x, $y, $z, $impact);
                BlockControls::pressProjectileButton($this->world, $x, $y, $z, $block);
                return true;
            }
        }

        return false;
    }

    protected function isEmbeddedBlockPresent(int $x, int $y, int $z) : bool{
        return $this->world->isChunkLoaded($x >> 4, $z >> 4) && ($this->isSolidAt($x, $y, $z) ||
            $this->world->getBlock($x, $y, $z)->hasProperty(BlockProperties::BUTTON_PRESSED_BIT));
    }

    protected function updateRotation() : void{
        $flat = sqrt($this->motion->x ** 2 + $this->motion->z ** 2);
        $this->setRotation(rad2deg(atan2($this->motion->x, $this->motion->z)), rad2deg(atan2($this->motion->y, $flat)));
    }

    protected function isSolidAt(int $x, int $y, int $z) : bool{
        return $y >= Chunk::MIN_Y && $y <= Chunk::MAX_Y && $this->world->isChunkLoaded($x >> 4, $z >> 4) && BlockCollision::isSolid($this->world->getBlock($x, $y, $z));
    }

    protected function getBlockImpact(BlockState $block, int $x, int $y, int $z, Vector3 $point) : ?Vector3{
        return $point;
    }

    protected function getShapedBlockImpact(BlockState $block, int $x, int $y, int $z, Vector3 $point, float $faceOffset = 0.0) : ?Vector3{
        $bottom = $y;
        $top = $y + 1;
        $name = $block->getName();
        $inset = $name === BlockIds::DECORATED_POT ? self::DECORATED_POT_INSET : 0.0;

        if(str_ends_with($name, "_slab") && !BlockCollision::isDoubleSlab($name) && $block->hasProperty(BlockProperties::MINECRAFT_VERTICAL_HALF)){
            if($block->getProperty(BlockProperties::MINECRAFT_VERTICAL_HALF) === "top"){
                $bottom += 0.5;
            }else{
                $top -= 0.5;
            }
        }

        $minX = $x + $inset;
        $maxX = $x + 1 - $inset;
        $minZ = $z + $inset;
        $maxZ = $z + 1 - $inset;

        if($point->x < $minX || $point->x >= $maxX || $point->y < $bottom || $point->y >= $top || $point->z < $minZ || $point->z >= $maxZ){
            return null;
        }

        if($this->position->x >= $minX && $this->position->x < $maxX && $this->position->y >= $bottom && $this->position->y < $top &&
            $this->position->z >= $minZ && $this->position->z < $maxZ){
            return $this->position;
        }

        return self::getBoxContact($x, $bottom, $top, $z, $point, $this->motion, $inset, $faceOffset);
    }

    protected function isInWater() : bool{
        return $this->isWaterAt($this->position);
    }

    protected function isWaterAt(Vector3 $point) : bool{
        $name = $this->world->isChunkLoaded($point->getChunkX(), $point->getChunkZ()) && $point->y >= Chunk::MIN_Y && $point->y <= Chunk::MAX_Y
            ? $this->world->getBlock($point->getFloorX(), $point->getFloorY(), $point->getFloorZ())->getName()
            : "";

        return $name === "minecraft:water" || $name === "minecraft:flowing_water";
    }

    protected function getHitMargin() : float{
        return self::HIT_MARGIN;
    }

    private function getTargetAt(Vector3 $point) : Living|Cushion|null{
        $margin = $this->getHitMargin();

        foreach($this->world->getEntities() as $entity){
            if($entity instanceof Cushion && !$entity->isClosed() && $entity->distanceToBox($point) <= $this->getWidth() / 2){
                return $entity;
            }

            if(!$entity instanceof Living || $entity->isClosed() || !$entity->isAlive() || ($entity === $this->owner && $this->age <= $this->ownerSafeUntil) || $this->hasPierced($entity)){
                continue;
            }

            if($entity instanceof Player && (!$entity->isSpawned() || $entity->getGameMode() === GameMode::SPECTATOR)){
                continue;
            }

            $position = $entity->getPosition();
            [$width, $height] = $entity instanceof Human ? [Human::WIDTH, Human::HEIGHT] : [$entity->getWidth(), $entity->getHeight()];
            $half = $width / 2 + $margin;

            if($point->x > $position->x - $half && $point->x < $position->x + $half && $point->z > $position->z - $half && $point->z < $position->z + $half &&
                $point->y > $position->y - $margin && $point->y < $position->y + $height + $margin){
                return $entity;
            }
        }

        return null;
    }
}