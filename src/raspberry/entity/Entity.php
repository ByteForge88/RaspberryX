<?php

declare(strict_types=1);

namespace raspberry\entity;

use raspberry\event\entity\EntityDespawnEvent;
use raspberry\event\entity\EntityTeleportEvent;

use raspberry\entity\object\FallingBlock;
use raspberry\entity\object\ItemEntity;
use raspberry\entity\object\PrimedTNT;

use raspberry\nbt\tag\CompoundTag;

use raspberry\math\Vector3;

use raspberry\network\mcpe\protocol\AnimateEntityPacket;
use raspberry\network\mcpe\protocol\MotionPredictionHintsPacket;
use raspberry\network\mcpe\protocol\MoveActorDeltaPacket;

use raspberry\player\Player;

use raspberry\world\Position;
use raspberry\world\World;

use InvalidArgumentException;
use LogicException;

use function is_finite;
use function max;
use function sqrt;

/**
 * Anything that exists in a world and can move: players, mobs, dropped items, arrows...
 *
 * Every entity gets a runtime ID that is unique while the server runs. Bedrock also has a
 * "unique ID", RaspberryX uses the same number for both.
 */
abstract class Entity{

    private static int $nextRuntimeId = 1;

    protected int $id;

    protected World $world;

    /** position of the entity's feet */
    protected Vector3 $position;

    protected float $yaw = 0.0;
    protected float $pitch = 0.0;

    protected bool $closed = false;

    private bool $addedToWorld = false;

    /** @var array<int, Player> players this entity is currently shown to, by runtime ID */
    protected array $viewers = [];

    public function __construct(World $world, Vector3 $position, bool $spawn = true){
        $this->id = self::nextRuntimeId();
        $this->world = $world;
        $this->position = $position instanceof Position ? $position->asVector3() : $position;

        if($spawn){
            $this->spawn();
        }
    }

    /** @internal */
    public function spawn() : bool{
        if($this->closed || $this->addedToWorld || $this->world->isClosed()){
            return false;
        }

        $this->addedToWorld = true;
        $this->world->addEntity($this);
        return true;
    }

    public static function nextRuntimeId() : int{
        return self::$nextRuntimeId++;
    }

    abstract public function getNetworkTypeId() : string;

    public function getId() : int{
        return $this->id;
    }

    public function getWorld() : World{
        return $this->world;
    }

    public function getPosition() : Position{
        return Position::fromVector($this->position, $this->world);
    }

    /**
     * Distance from the feet to the eyes; 0 for entities without eyes.
     */
    public function getEyeHeight() : float{
        return 0.0;
    }

    /**
     * How far above the feet the client places the entity's position: the eyes for players.
     */
    public function getNetworkOffset() : float{
        return $this->getEyeHeight();
    }

    /**
     * Called every server tick by the world (players are ticked by their session).
     */
    public function tick(int $currentTick) : void{

    }

    /**
     * Starts a Bedrock animation for clients that can see this entity.
     */
    public function playAnimation(string $animation, string $nextState = "default", float $blendOutTime = 0.0, string $stopExpression = "0",
        string $controller = "__runtime_controller", int $stopExpressionVersion = 0) : void{
        if($animation === "" || !is_finite($blendOutTime) || $blendOutTime < 0.0 ||
            $stopExpressionVersion < 0 || $stopExpressionVersion > 0x7fffffff){
            throw new InvalidArgumentException("Invalid entity animation");
        }

        if($this->closed){
            return;
        }

        $packet = new AnimateEntityPacket();
        $packet->animation = $animation;
        $packet->nextState = $nextState;
        $packet->stopExpression = $stopExpression;
        $packet->stopExpressionVersion = $stopExpressionVersion;
        $packet->controller = $controller;
        $packet->blendOutTime = $blendOutTime;
        $packet->actorRuntimeIds = [$this->id];

        foreach($this->viewers as $viewer){
            $viewer->getNetworkSession()->sendDataPacket($packet);
        }

        if($this instanceof Player && $this->isSpawned()){
            $this->getNetworkSession()->sendDataPacket($packet);
        }
    }

    public function broadcastMotionPredictionHint(Vector3 $motion, bool $onGround) : void{
        if(!is_finite($motion->x) || !is_finite($motion->y) || !is_finite($motion->z)){
            throw new InvalidArgumentException("Motion prediction values must be finite");
        }

        if($this->closed){
            return;
        }

        $packet = new MotionPredictionHintsPacket($this->id, $motion->x, $motion->y, $motion->z, $onGround);

        foreach($this->viewers as $viewer){
            $viewer->getNetworkSession()->sendDataPacket($packet);
        }

        if($this instanceof Player && $this->isSpawned()){
            $this->getNetworkSession()->sendDataPacket($packet);
        }
    }

    /**
     * Size of the box the entity takes up, centered on its feet; 0 for entities that have none.
     */
    public function getWidth() : float{
        return 0.0;
    }

    public function getHeight() : float{
        return 0.0;
    }

    /**
     * How far $point is from the entity's box, 0 when it is inside.
     */
    public function distanceToBox(Vector3 $point) : float{
        $half = $this->getWidth() / 2;
        $dx = max($this->position->x - $half - $point->x, 0.0, $point->x - $this->position->x - $half);
        $dy = max($this->position->y - $point->y, 0.0, $point->y - $this->position->y - $this->getHeight());
        $dz = max($this->position->z - $half - $point->z, 0.0, $point->z - $this->position->z - $half);

        return sqrt($dx * $dx + $dy * $dy + $dz * $dz);
    }

    public function getEyePosition() : Vector3{
        return $this->position->add(0, $this->getEyeHeight(), 0);
    }

    public function getYaw() : float{
        return $this->yaw;
    }

    public function getPitch() : float{
        return $this->pitch;
    }

    public function setRotation(float $yaw, float $pitch) : void{
        $this->yaw = $yaw;
        $this->pitch = $pitch;
    }

    /**
     * Updates the stored position. Does not tell any client about it.
     */
    public function setPosition(Vector3 $position) : void{
        if($this->closed){
            throw new LogicException("Cannot move a closed entity");
        }

        $this->position = $position instanceof Position ? $position->asVector3() : $position;
    }

    /**
     * Moves and turns the entity and shows the movement to its viewers.
     *
     * @return bool false when nothing changed
     */
    public function move(Vector3 $position, float $yaw, float $pitch) : bool{
        if(!$this->applyMove($position, $yaw, $pitch)){
            return false;
        }

        foreach($this->viewers as $viewer){
            $viewer->getNetworkSession()->moveEntity($this);
        }

        return true;
    }

    /**
     * Moves an actor immediately on the server and interpolates the update for its viewers.
     */
    public function moveWithInterpolation(Vector3 $position, float $yaw, float $pitch, int $ticks) : bool{
        if($this instanceof Human || $ticks < 1 || !is_finite($yaw) || !is_finite($pitch) ||
            !is_finite($position->x) || !is_finite($position->y) || !is_finite($position->z)){
            throw new InvalidArgumentException("Interpolated moves need a non-player actor, finite coordinates and rotation, and a positive duration");
        }

        $previous = $this->position;
        $previousYaw = $this->yaw;
        $previousPitch = $this->pitch;
        $viewers = $this->viewers;

        if(!$this->applyMove($position, $yaw, $pitch)){
            return false;
        }

        if($previous->getChunkX() !== $position->getChunkX() || $previous->getChunkZ() !== $position->getChunkZ()){
            $this->updateViewers();
        }

        $packet = new MoveActorDeltaPacket($this->id, $ticks);
        $packet->x = $previous->x === $position->x ? null : $position->x;
        $packet->y = $previous->y === $position->y ? null : $position->y + $this->getNetworkOffset();
        $packet->z = $previous->z === $position->z ? null : $position->z;
        $packet->pitch = $previousPitch === $pitch ? null : $pitch;
        $packet->yaw = $previousYaw === $yaw ? null : $yaw;
        $packet->headYaw = $this instanceof Mob ? $this->getHeadYaw() : null;
        $packet->onGround = $this->isOnGroundForMovement();

        foreach($this->viewers as $id => $viewer){
            if(isset($viewers[$id])){
                $viewer->getNetworkSession()->sendDataPacket($packet);
            }
        }

        return true;
    }

    private function applyMove(Vector3 $position, float $yaw, float $pitch) : bool{
        if($this->position->equals($position) && $this->yaw === $yaw && $this->pitch === $pitch){
            return false;
        }

        $this->setPosition($position);
        $this->setRotation($yaw, $pitch);
        return true;
    }

    /**
     * @internal
     */
    public function isOnGroundForMovement() : bool{
        return ($this instanceof ItemEntity || $this instanceof Mob || $this instanceof PrimedTNT || $this instanceof FallingBlock) && $this->isOnGround();
    }

    /**
     * Moves the entity, to another world too. Plugins can stop it or send it somewhere else
     * with EntityTeleportEvent.
     */
    public function teleport(Vector3 $position, ?float $yaw = null, ?float $pitch = null, ?World $world = null) : void{
        if($this->closed){
            throw new LogicException("Cannot teleport a closed entity");
        }

        if($world === null && $position instanceof Position){
            $world = $position->getWorld();
        }

        if(EntityTeleportEvent::hasHandlers()){
            $event = new EntityTeleportEvent($this, $this->world, $this->position, $world ?? $this->world, $position);
            $event->call();

            if($event->isCancelled()){
                return;
            }

            $position = $event->getTo();
            $world = $event->getToWorld();
        }

        if($world?->isClosed()){
            throw new LogicException("Cannot teleport to a closed world");
        }

        $this->doTeleport($position, $yaw, $pitch, $world);
    }

    protected function doTeleport(Vector3 $position, ?float $yaw, ?float $pitch, ?World $world) : void{

        if($world !== null && $world !== $this->world){
            $this->despawnFromAll();
            $this->world->removeEntity($this);
            $this->world = $world;
            if($this->addedToWorld){
                $world->addEntity($this);
            }
        }

        $this->setPosition($position);
        $this->setRotation($yaw ?? $this->yaw, $pitch ?? $this->pitch);

        foreach($this->viewers as $viewer){
            $viewer->getNetworkSession()->moveEntity($this, true);
        }
    }

    /**
     * Shows this entity to a player.
     */
    public function spawnTo(Player $player) : void{
        if($player === $this || $this->closed || !$this->addedToWorld || isset($this->viewers[$player->getId()]) || !$this->isVisibleTo($player)){
            return;
        }

        $this->viewers[$player->getId()] = $player;
        $player->getNetworkSession()->spawnEntity($this);
    }

    /**
     * Whether $player may see this entity at all, spawnTo() does nothing when it may not.
     */
    public function isVisibleTo(Player $player) : bool{
        return true;
    }

    protected function updateViewers() : void{
        $chunkX = $this->position->getChunkX();
        $chunkZ = $this->position->getChunkZ();

        foreach($this->viewers as $viewer){
            if(!$viewer->isOnline()){
                $this->despawnFrom($viewer, false);
            }elseif($viewer->getWorld() !== $this->world || !$viewer->getNetworkSession()->hasChunk($chunkX, $chunkZ)){
                $this->despawnFrom($viewer);
            }
        }

        foreach($this->world->getPlayers() as $player){
            if($player->isSpawned() && $player->getNetworkSession()->hasChunk($chunkX, $chunkZ)){
                $this->spawnTo($player);
            }
        }
    }

    /**
     * Hides this entity from a player.
     *
     * @param bool $send false when the player is leaving and does not need the packet
     */
    public function despawnFrom(Player $player, bool $send = true) : void{
        if(!isset($this->viewers[$player->getId()])){
            return;
        }

        unset($this->viewers[$player->getId()]);

        if($send){
            $player->getNetworkSession()->despawnEntity($this);
        }
    }

    public function despawnFromAll() : void{
        foreach($this->viewers as $viewer){
            $this->despawnFrom($viewer);
        }
    }

    /**
     * @return array<int, Player>
     */
    public function getViewers() : array{
        return $this->viewers;
    }

    public function isClosed() : bool{
        return $this->closed;
    }

    /**
     * What goes into the world's save for this entity, null for one that is not kept.
     */
    public function save() : ?CompoundTag{
        return null;
    }

    public function close() : void{
        if($this->closed){
            return;
        }

        if(!$this->addedToWorld){
            $this->closed = true;
            return;
        }

        (new EntityDespawnEvent($this))->call();

        $this->despawnFromAll();

        $this->closed = true;
        $this->world->removeEntity($this);
    }
}