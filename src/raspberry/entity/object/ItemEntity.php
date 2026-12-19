<?php

declare(strict_types=1);

namespace raspberry\entity\object;

use raspberry\block\BlockCollision;
use raspberry\block\BlockIds;
use raspberry\block\growth\Nearby;

use raspberry\entity\Entity;
use raspberry\entity\Human;

use raspberry\event\player\PlayerPickupItemEvent;

use raspberry\item\Item;
use raspberry\item\ItemIds;
use raspberry\item\ItemProperties;
use raspberry\item\ItemSerializer;

use raspberry\math\Vector3;

use raspberry\nbt\NbtException;
use raspberry\nbt\tag\CompoundTag;

use raspberry\network\mcpe\protocol\TakeItemActorPacket;

use raspberry\player\GameMode;
use raspberry\player\Achievements;
use raspberry\player\Player;

use raspberry\world\Chunk;
use raspberry\world\World;

use InvalidArgumentException;

use function abs;
use function ceil;
use function floor;
use function max;
use function min;

class ItemEntity extends Entity{

    public const string NETWORK_ID = "minecraft:item";

    public const float SIZE = 0.25;

    public const float GRAVITY = 0.04;
    public const float DRAG = 0.02;
    public const float GROUND_FRICTION = 0.6;

    public const int DESPAWN_TICKS = 6000;

    public const int DEFAULT_PICKUP_DELAY = 10;

    public const int THROWN_PICKUP_DELAY = 40;

    public const int VOID_DEPTH = 64;

    private const int MERGE_TICKS = 10;
    private const int VIEWER_UPDATE_TICKS = 20;
    private const float WATER_FRICTION = 0.99;
    private const float LAVA_FRICTION = 0.95;
    private const float LAVA_RISE = 0.001095;
    private const int LAVA_BURN_TICKS = 3;
    private const int FIRE_HEALTH = 5;
    private const int FIRE_DAMAGE_INTERVAL = 20;
    private const float WATER_RISE = 0.0011;
    private const float WATER_RISE_LIMIT = 0.06;

    private Item $item;

    private Vector3 $motion;

    private int $pickupDelay;

    private int $age = 0;

    private int $lavaTicks = 0;

    private int $fireDamage = 0;

    private int $fireDamageDelay = 0;

    private bool $onGround = false;

    private bool $viewersUpdated = false;

    private ?string $throwerUuid = null;

    public function __construct(World $world, Vector3 $position, Item $item, ?Vector3 $motion = null, int $pickupDelay = self::DEFAULT_PICKUP_DELAY){
        if($item->isNull()){
            throw new InvalidArgumentException("Cannot drop an empty item");
        }

        $this->item = clone $item;
        $this->motion = $motion ?? Vector3::zero();
        $this->pickupDelay = $pickupDelay;

        parent::__construct($world, $position);
    }

    /**
     * An item saved with its chunk, null when the tag is broken.
     */
    public static function fromSave(World $world, CompoundTag $tag) : ?self{
        [$x, $y, $z] = [$tag->getDouble("X"), $tag->getDouble("Y"), $tag->getDouble("Z")];
        $itemTag = $tag->getCompoundTag("Item");

        if($x === null || $y === null || $z === null || $itemTag === null){
            return null;
        }

        try{
            $item = ItemSerializer::deserialize($itemTag);
        }catch(NbtException){
            return null;
        }

        if($item->isNull()){
            return null;
        }

        $entity = new self($world, new Vector3($x, $y, $z), $item, new Vector3($tag->getFloat("MotionX", 0.0) ?? 0.0, $tag->getFloat("MotionY", 0.0) ?? 0.0, $tag->getFloat("MotionZ", 0.0) ?? 0.0), $tag->getShort("PickupDelay", 0) ?? 0);
        $entity->age = $tag->getShort("Age", 0) ?? 0;
        if($item->getId() === ItemIds::DIAMOND){
            $entity->throwerUuid = $tag->getString("ThrowerUuid");
        }
        $entity->lavaTicks = max(0, min(self::LAVA_BURN_TICKS - 1, $tag->getByte("LavaTicks", 0) ?? 0));
        $entity->fireDamage = max(0, min(self::FIRE_HEALTH - 1, $tag->getByte("FireDamage", 0) ?? 0));
        $entity->fireDamageDelay = $entity->fireDamage === 0 ? 0 : max(0, min(self::FIRE_DAMAGE_INTERVAL, $tag->getByte("FireDamageDelay", 0) ?? 0));

        return $entity;
    }

    public function save() : ?CompoundTag{
        if($this->closed || $this->item->isNull()){
            return null;
        }

        $tag = new CompoundTag();
        $tag->setString("identifier", $this->getNetworkTypeId());
        $tag->setDouble("X", $this->position->x);
        $tag->setDouble("Y", $this->position->y);
        $tag->setDouble("Z", $this->position->z);
        $tag->setFloat("MotionX", $this->motion->x);
        $tag->setFloat("MotionY", $this->motion->y);
        $tag->setFloat("MotionZ", $this->motion->z);
        $tag->setShort("PickupDelay", min($this->pickupDelay, 32767));
        $tag->setShort("Age", min($this->age, 32767));
        if($this->lavaTicks > 0){
            $tag->setByte("LavaTicks", $this->lavaTicks);
        }

        if($this->fireDamage > 0){
            $tag->setByte("FireDamage", $this->fireDamage);
            $tag->setByte("FireDamageDelay", $this->fireDamageDelay);
        }

        if($this->throwerUuid !== null){
            $tag->setString("ThrowerUuid", $this->throwerUuid);
        }

        $tag->setTag("Item", ItemSerializer::serialize($this->item));
        return $tag;
    }

    public function getNetworkTypeId() : string{
        return "minecraft:item";//EntityIds doesnt include this
    }

    public function getNetworkOffset() : float{
        return self::SIZE / 2;
    }

    public function getItem() : Item{
        return clone $this->item;
    }

    /**
     * @internal
     */
    public function recordThrower(Player $player) : void{
        if($this->item->getId() === ItemIds::DIAMOND){
            $this->throwerUuid = $player->getUuid()->toString();
        }
    }

    public function getMotion() : Vector3{
        return $this->motion;
    }

    public function setMotion(Vector3 $motion) : void{
        $this->motion = $motion;
    }

    public function getPickupDelay() : int{
        return $this->pickupDelay;
    }

    public function getAge() : int{
        return $this->age;
    }

    public function isOnGround() : bool{
        return $this->onGround;
    }

    public function tick(int $currentTick) : void{
        if($this->closed){
            return;
        }

        if(++$this->age >= self::DESPAWN_TICKS || $this->position->y < $this->world->getMinY() - self::VOID_DEPTH){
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

        $this->tickMovement();

        if($this->closed){
            return;
        }

        $this->tickFire();

        if($this->closed){
            return;
        }

        if($this->pickupDelay > 0){
            --$this->pickupDelay;
        }elseif($this->tryPickup()){
            return;
        }

        if(($this->age + $this->id) % self::MERGE_TICKS === 0){
            $this->tryMerge();
        }
    }

    private function tickFire() : void{
        if(ItemProperties::isLavaResistant($this->item->getId())){
            return;
        }

        $damage = $this->getFireContactDamage();

        if($damage > 0){
            $this->fireDamage += $damage;
            $this->fireDamageDelay = self::FIRE_DAMAGE_INTERVAL;
        }elseif($this->fireDamageDelay > 0){
            $position = $this->position;
            $liquid = $this->world->getLiquidCurrent($position, self::SIZE, self::SIZE);
            [$x, $y, $z] = [$position->getFloorX(), $position->getFloorY(), $position->getFloorZ()];

            if(($liquid !== null && !$liquid["lava"]) || Nearby::name($this->world, $x, $y, $z) === BlockIds::POWDER_SNOW ||
                $this->world->isRainingAt($x, $y, $z)){
                $this->fireDamageDelay = 0;
            }elseif(--$this->fireDamageDelay === 0){
                ++$this->fireDamage;
                $this->fireDamageDelay = self::FIRE_DAMAGE_INTERVAL;
            }
        }

        if($this->fireDamage >= self::FIRE_HEALTH){
            $this->close();
        }
    }

    private function getFireContactDamage() : int{
        $position = $this->position;
        $half = self::SIZE / 2;
        $maxX = (int) ceil($position->x + $half);
        $maxZ = (int) ceil($position->z + $half);
        $minY = max($this->world->getMinY(), $position->getFloorY());
        $maxY = min($this->world->getMaxY() + 1, (int) ceil($position->y + self::SIZE));
        $damage = 0;

        for($x = (int) floor($position->x - $half); $x < $maxX; ++$x){
            for($z = (int) floor($position->z - $half); $z < $maxZ; ++$z){
                $chunk = $this->world->getChunk($x >> 4, $z >> 4);

                if($chunk === null){
                    continue;
                }

                for($y = $minY; $y < $maxY; ++$y){
                    $name = $chunk->getBlock($x & 15, $y, $z & 15)->getName();

                    if($name === BlockIds::SOUL_FIRE){
                        return 3;
                    }

                    if($name === BlockIds::FIRE){
                        $damage = 2;
                    }
                }
            }
        }

        return $damage;
    }

    private function tickMovement() : void{
        $x = $this->position->x;
        $y = $this->position->y;
        $z = $this->position->z;

        if($this->isSolidAt((int) floor($x), (int) floor($y + 0.001), (int) floor($z))){
            $this->onGround = false;
            $this->motion = new Vector3(0.0, 0.1, 0.0);
            $this->move(new Vector3($x, $y + 0.1, $z), 0.0, 0.0);
            return;
        }

        $drag = 1 - self::DRAG;
        $liquid = $this->world->getLiquidCurrent($this->position, self::SIZE, self::SIZE);

        if($liquid !== null){
            if($liquid["lava"] && !ItemProperties::isLavaResistant($this->item->getId()) && ++$this->lavaTicks >= self::LAVA_BURN_TICKS){
                $this->close();
                return;
            }

            $current = $liquid["motion"];
            $friction = $liquid["buoyant"] ? ($liquid["lava"] ? self::LAVA_FRICTION : self::WATER_FRICTION) : 1.0;
            $motionX = ($this->motion->x + $current->x) * $friction;
            $motionY = $this->motion->y + $current->y;
            $motionZ = ($this->motion->z + $current->z) * $friction;

            if($liquid["buoyant"]){
                $rise = $liquid["lava"] ? self::LAVA_RISE : self::WATER_RISE * self::WATER_FRICTION;
                $motionY = $motionY * self::WATER_FRICTION + ($motionY < self::WATER_RISE_LIMIT ? $rise : 0.0);
            }else{
                $motionY -= self::GRAVITY;
            }
        }else{
            $friction = $this->onGround ? $drag * self::GROUND_FRICTION : $drag;
            $motionX = $this->motion->x * $friction;
            $motionY = ($this->motion->y - self::GRAVITY) * $drag;
            $motionZ = $this->motion->z * $friction;
        }

        [$dx, $dy, $dz] = $this->collide($motionX, $motionY, $motionZ);

        $this->onGround = $motionY < 0 && $dy !== $motionY;
        $liquidDrag = $liquid !== null ? $drag : 1.0;

        $this->motion = new Vector3(
            $dx !== $motionX || abs($motionX) < 0.001 ? 0.0 : $motionX * $liquidDrag,
            $dy !== $motionY ? 0.0 : $motionY * $liquidDrag,
            $dz !== $motionZ || abs($motionZ) < 0.001 ? 0.0 : $motionZ * $liquidDrag
        );

        if($dx !== 0.0 || $dy !== 0.0 || $dz !== 0.0){
            $this->move(new Vector3($x + $dx, $y + $dy, $z + $dz), 0.0, 0.0);
        }
    }

    /**
     * @return array{float, float, float}
     */
    private function collide(float $dx, float $dy, float $dz) : array{
        $half = self::SIZE / 2;
        $box = [$this->position->x - $half, $this->position->y, $this->position->z - $half, $this->position->x + $half, $this->position->y + self::SIZE, $this->position->z + $half];
        $blocks = [];

        for($bx = (int) floor(min($box[0], $box[0] + $dx)); $bx <= (int) floor(max($box[3], $box[3] + $dx)); ++$bx){
            for($by = (int) floor(min($box[1], $box[1] + $dy)); $by <= (int) floor(max($box[4], $box[4] + $dy)); ++$by){
                for($bz = (int) floor(min($box[2], $box[2] + $dz)); $bz <= (int) floor(max($box[5], $box[5] + $dz)); ++$bz){
                    if($this->isSolidAt($bx, $by, $bz)){
                        $blocks[] = [$bx, $by, $bz, $bx + 1, $by + 1, $bz + 1];
                    }
                }
            }
        }

        foreach([1, 0, 2] as $axis){
            $delta = [$dx, $dy, $dz][$axis];

            if($delta === 0.0){
                continue;
            }

            foreach($blocks as $block){
                $delta = self::clip($box, $block, $axis, $delta);
            }

            $box[$axis] += $delta;
            $box[$axis + 3] += $delta;

            match($axis){
                0 => $dx = $delta,
                1 => $dy = $delta,
                2 => $dz = $delta
            };
        }

        return [$dx, $dy, $dz];
    }

    /**
     * @param array<int, float> $box
     * @param array<int, int|float> $block
     */
    private static function clip(array $box, array $block, int $axis, float $delta) : float{
        foreach([0, 1, 2] as $other){
            if($other !== $axis && ($box[$other + 3] <= $block[$other] || $box[$other] >= $block[$other + 3])){
                return $delta;
            }
        }

        if($delta > 0 && $box[$axis + 3] <= $block[$axis]){
            return min($delta, $block[$axis] - $box[$axis + 3]);
        }

        if($delta < 0 && $box[$axis] >= $block[$axis + 3]){
            return max($delta, $block[$axis + 3] - $box[$axis]);
        }

        return $delta;
    }

    private function isSolidAt(int $x, int $y, int $z) : bool{
        if($y < Chunk::MIN_Y || $y > Chunk::MAX_Y || !$this->world->isChunkLoaded($x >> 4, $z >> 4)){
            return false;
        }

        return BlockCollision::isSolid($this->world->getBlock($x, $y, $z));
    }

    private function isNear(float $minX, float $minY, float $minZ, float $maxX, float $maxY, float $maxZ) : bool{
        $half = self::SIZE / 2 + 1;
        $position = $this->position;

        return $maxX > $position->x - $half && $minX < $position->x + $half &&
            $maxY > $position->y - 0.5 && $minY < $position->y + self::SIZE + 0.5 &&
            $maxZ > $position->z - $half && $minZ < $position->z + $half;
    }

    private function tryPickup() : bool{
        foreach($this->world->getPlayers() as $player){
            if(!$player->isSpawned() || $player->isDead() || $player->getGameMode() === GameMode::SPECTATOR){
                continue;
            }

            $feet = $player->getPosition();
            $half = Human::WIDTH / 2;

            if(!$this->isNear($feet->x - $half, $feet->y, $feet->z - $half, $feet->x + $half, $feet->y + Human::HEIGHT, $feet->z + $half)){
                continue;
            }

            if(PlayerPickupItemEvent::hasHandlers()){
                $event = new PlayerPickupItemEvent($player, $this);
                $event->call();

                if($event->isCancelled()){
                    continue;
                }
            }

            $leftover = $player->getInventory()->addItem($this->item)[0] ?? null;

            if($leftover !== null && $leftover->getCount() === $this->item->getCount()){
                continue;
            }

            $packet = TakeItemActorPacket::create($this->id, $player->getId());
            $player->getNetworkSession()->sendDataPacket($packet);
            Achievements::onPickup($player, $this->item->getId());

            if($this->throwerUuid !== null && $this->throwerUuid !== $player->getUuid()->toString()){
                foreach($player->getNetworkSession()->getServer()->getInGamePlayers() as $thrower){
                    if($thrower->getUuid()->toString() === $this->throwerUuid){
                        $thrower->awardAchievement(Achievements::DIAMONDS_TO_YOU);
                        break;
                    }
                }
            }

            foreach($this->viewers as $viewer){
                if($viewer !== $player){
                    $viewer->getNetworkSession()->sendDataPacket($packet);
                }
            }

            $this->close();

            if($leftover !== null){
                $rest = new ItemEntity($this->world, $this->position, $leftover, null, 0);
                $rest->throwerUuid = $this->throwerUuid;
                $rest->fireDamage = $this->fireDamage;
                $rest->fireDamageDelay = $this->fireDamageDelay;
            }

            return true;
        }

        return false;
    }

    private function tryMerge() : void{
        $max = $this->item->getMaxStackSize();

        if($this->item->getCount() >= $max){
            return;
        }

        $half = self::SIZE / 2;

        foreach($this->world->getEntities() as $other){
            if(!$other instanceof ItemEntity || $other === $this || $other->closed || $other->throwerUuid !== $this->throwerUuid){
                continue;
            }

            $item = $other->item;
            $position = $other->position;

            if($item->getCount() >= $max || !$item->canStackWith($this->item) || !$this->isNear($position->x - $half, $position->y, $position->z - $half, $position->x + $half, $position->y + self::SIZE, $position->z + $half)){
                continue;
            }

            $total = $item->getCount() + $this->item->getCount();
            $merged = new self($this->world, $position, (clone $item)->setCount(min($total, $max)), $other->motion, max($this->pickupDelay, $other->pickupDelay));
            $merged->age = min($this->age, $other->age);
            $merged->throwerUuid = $this->throwerUuid;
            $merged->lavaTicks = max($this->lavaTicks, $other->lavaTicks);
            $merged->fireDamage = max($this->fireDamage, $other->fireDamage);
            $merged->fireDamageDelay = max($this->fireDamageDelay, $other->fireDamageDelay);

            if($total > $max){
                $rest = new self($this->world, $this->position, (clone $this->item)->setCount($total - $max), $this->motion, $this->pickupDelay);
                $rest->age = $this->age;
                $rest->throwerUuid = $this->throwerUuid;
                $rest->lavaTicks = $this->lavaTicks;
                $rest->fireDamage = $this->fireDamage;
                $rest->fireDamageDelay = $this->fireDamageDelay;
            }

            $other->close();
            $this->close();
            return;
        }
    }
}