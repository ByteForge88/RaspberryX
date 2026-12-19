<?php

declare(strict_types=1);

namespace raspberry\entity\projectile;

use raspberry\block\BlockIds;
use raspberry\block\BlockState;

use raspberry\entity\Entity;
use raspberry\entity\EntityIds;
use raspberry\entity\Human;
use raspberry\entity\object\ItemEntity;
use raspberry\entity\object\LightningBolt;
use raspberry\entity\Living;
use raspberry\entity\damage\DamageSource;

use raspberry\event\world\LightningStrikeEvent;

use raspberry\item\Item;
use raspberry\item\ItemIds;
use raspberry\item\ItemSerializer;
use raspberry\item\enchantment\Enchantment;

use raspberry\math\Vector3;

use raspberry\nbt\NbtException;
use raspberry\nbt\tag\CompoundTag;

use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\SetActorDataPacket;
use raspberry\network\mcpe\protocol\SetActorMotionPacket;
use raspberry\network\mcpe\protocol\TakeItemActorPacket;
use raspberry\network\mcpe\protocol\types\EntityMetadata;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use raspberry\player\GameMode;
use raspberry\player\Player;

use raspberry\world\World;

use function abs;
use function min;
use function mt_getrandmax;
use function mt_rand;

class ThrownTrident extends Projectile{

    public const float DAMAGE = 8.0;

    private const int GROUND_LIFE = 1200;

    private bool $dealtDamage = false;

    /** @var array{int, int, int}|null */
    private ?array $stuckIn = null;

    private int $groundTicks = 0;

    private bool $returning = false;

    private ?string $ownerXuid;

    private ?Item $item;

    private bool $creative;

    public function __construct(World $world, Vector3 $position, Vector3 $motion, ?Entity $owner, ?Item $item = null, bool $creative = false, bool $spawn = true){
        $this->item = $item;
        $this->creative = $creative;

        $this->ownerXuid = $owner instanceof Player ? $owner->getXuid() : null;
        parent::__construct($world, $position, $motion, $owner, $spawn);
    }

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

        if($item->getId() !== ItemIds::TRIDENT || $item->getCount() !== 1){
            return null;
        }

        $motion = new Vector3($tag->getFloat("MotionX", 0.0) ?? 0.0, $tag->getFloat("MotionY", 0.0) ?? 0.0, $tag->getFloat("MotionZ", 0.0) ?? 0.0);
        $trident = new self($world, new Vector3($x, $y, $z), $motion, null, $item);
        $trident->ownerXuid = $tag->getString("OwnerXuid");
        $trident->dealtDamage = $tag->getByte("DealtDamage", 0) !== 0;
        $trident->returning = $tag->getByte("Returning", 0) !== 0;
        [$bx, $by, $bz] = [$tag->getInt("StuckX"), $tag->getInt("StuckY"), $tag->getInt("StuckZ")];

        if($bx !== null && $by !== null && $bz !== null){
            $trident->stuckIn = [$bx, $by, $bz];
        }

        return $trident;
    }

    public function save() : ?CompoundTag{
        if($this->item === null || $this->creative || $this->closed){
            return null;
        }

        $tag = new CompoundTag();
        $tag->setString("identifier", EntityIds::THROWN_TRIDENT);
        $tag->setDouble("X", $this->position->x);
        $tag->setDouble("Y", $this->position->y);
        $tag->setDouble("Z", $this->position->z);
        $tag->setFloat("MotionX", $this->motion->x);
        $tag->setFloat("MotionY", $this->motion->y);
        $tag->setFloat("MotionZ", $this->motion->z);
        $tag->setByte("DealtDamage", $this->dealtDamage ? 1 : 0);
        $tag->setByte("Returning", $this->returning ? 1 : 0);
        $tag->setTag("Item", ItemSerializer::serialize($this->item));

        if($this->ownerXuid !== null){
            $tag->setString("OwnerXuid", $this->ownerXuid);
        }

        if($this->stuckIn !== null){
            [$x, $y, $z] = $this->stuckIn;
            $tag->setInt("StuckX", $x);
            $tag->setInt("StuckY", $y);
            $tag->setInt("StuckZ", $z);
        }

        return $tag;
    }

    public function getOwner() : ?Entity{
        $owner = parent::getOwner();

        if($owner !== null || $this->ownerXuid === null){
            return $owner;
        }

        foreach($this->world->getPlayers() as $player){
            if(!$player->isClosed() && $player->getXuid() === $this->ownerXuid){
                return $this->owner = $player;
            }
        }

        return null;
    }

    public function createMetadata() : EntityMetadata{
        $metadata = parent::createMetadata();
        $metadata->setFlag(EntityMetadata::FLAG_ENCHANTED, $this->item !== null && $this->item->getEnchantments() !== []);
        $metadata->setFlag(EntityMetadata::FLAG_RETURN_TRIDENT, $this->returning);
        $metadata->setFlag(EntityMetadata::FLAG_HAS_GRAVITY, !$this->returning);
        return $metadata;
    }

    public function getNetworkTypeId() : string{
        return EntityIds::THROWN_TRIDENT;
    }

    public function getWidth() : float{
        return 0.25;
    }

    public function getHeight() : float{
        return 0.35;
    }

    protected function getGravity() : float{
        return 0.1;
    }

    protected function getDrag() : float{
        return 0.99;
    }

    protected function hitsEntities() : bool{
        return !$this->dealtDamage;
    }

    protected function getMaxAge() : int{
        return $this->item !== null && !$this->creative ? PHP_INT_MAX : parent::getMaxAge();
    }

    public function tick(int $currentTick) : void{
        if($this->closed){
            return;
        }

        $loyalty = $this->ownerXuid !== null || $this->owner instanceof Player
            ? $this->item?->getEnchantmentLevel(Enchantment::LOYALTY) ?? 0
            : 0;

        if($loyalty > 0 && !$this->returning && ($this->stuckIn !== null || $this->position->y <= $this->world->getMinY() - 15)){
            $this->returning = true;
            $packet = SetActorDataPacket::create($this->id, $this->createMetadata(), $currentTick);

            foreach($this->viewers as $viewer){
                $viewer->getNetworkSession()->sendDataPacket($packet);
            }

            $this->playSound(LevelSoundEvent::ITEM_TRIDENT_RETURN);
        }

        if($this->returning){
            $this->returnToOwner($loyalty);
            return;
        }

        if($this->stuckIn === null){
            parent::tick($currentTick);
            return;
        }

        if(($this->item === null || $this->creative) && ++$this->groundTicks >= self::GROUND_LIFE){
            $this->close();
            return;
        }

        [$x, $y, $z] = $this->stuckIn;

        if(!$this->world->isChunkLoaded($x >> 4, $z >> 4)){
            return;
        }

        if(!$this->isSolidAt($x, $y, $z)){
            $this->stuckIn = null;
            $this->dealtDamage = false;
            $this->setMotion(new Vector3((mt_rand() / mt_getrandmax()) * 0.2, (mt_rand() / mt_getrandmax()) * 0.2, (mt_rand() / mt_getrandmax()) * 0.2));
            return;
        }

        if($this->item !== null){
            if($currentTick % 20 === 0){
                $this->updateViewers();
            }

            foreach($this->world->getPlayers() as $player){
                $feet = $player->getPosition();

                if(abs($feet->x - $this->position->x) <= 0.9 && abs($feet->z - $this->position->z) <= 0.9 &&
                    $this->position->y >= $feet->y - 0.5 && $this->position->y <= $feet->y + Human::HEIGHT + 0.5 &&
                    $this->pickUp($player)){
                    return;
                }
            }
        }
    }

    private function returnToOwner(int $loyalty) : void{
        $owner = $this->getOwner();

        if(!$owner instanceof Player || !$owner->isSpawned() || $owner->getWorld() !== $this->world){
            return;
        }

        if($owner->isDead() || $owner->getGameMode() === GameMode::SPECTATOR ||
            ($this->creative && !$owner->getGameMode()->hasInstantBuild())){
            if($this->item !== null && !$this->creative){
                new ItemEntity($this->world, $this->position, $this->item);
            }

            $this->close();
            return;
        }

        $eyes = $owner->getEyePosition();
        $distance = $eyes->distance($this->position);

        if($distance <= 1.0 && $this->pickUp($owner)){
            return;
        }

        if($distance > 0.02){
            $speed = min(0.35 + 0.35 * $loyalty, $distance);
            $motion = self::aim($eyes->x - $this->position->x, $eyes->y - $this->position->y, $eyes->z - $this->position->z, $speed, 0.0);
            $this->setMotion($motion);
            $this->move($this->position->add($motion->x, $motion->y, $motion->z), $this->yaw, $this->pitch);
            $this->updateViewers();
        }
    }

    private function pickUp(Player $player) : bool{
        if($this->item === null || !$player->isSpawned() || $player->isDead() || $player->getGameMode() === GameMode::SPECTATOR){
            return false;
        }

        if($this->creative){
            if($player !== $this->getOwner() || !$player->getGameMode()->hasInstantBuild()){
                return false;
            }
        }elseif($player->getInventory()->addItem($this->item) !== []){
            return false;
        }

        $packet = TakeItemActorPacket::create($this->id, $player->getId());

        foreach($this->viewers + [$player->getId() => $player] as $viewer){
            $viewer->getNetworkSession()->sendDataPacket($packet);
        }

        $this->close();
        return true;
    }

    public static function getImpalingDamage(Item $item, Living $target) : float{
        $level = $item->getEnchantmentLevel(Enchantment::IMPALING);

        if($level === 0){
            return 0.0;
        }

        $position = $target->getPosition();

        return ($target->isInWater() || $target->getWorld()->isRainingAt($position->getFloorX(), $position->getFloorY(), $position->getFloorZ())) ? 2.5 * $level : 0.0;
    }

    protected function onHitEntity(Living $target, Vector3 $point) : void{
        $this->dealtDamage = true;

        $owner = $this->getOwner();
        $pvpAllowed = !$owner instanceof Player || !$target instanceof Player || $owner->getServer()->isPvpEnabled();
        $damage = self::DAMAGE + ($this->item === null ? 0.0 : self::getImpalingDamage($this->item, $target));

        if($pvpAllowed && $target->damage(new DamageSource(DamageSource::CAUSE_PROJECTILE, $damage, $owner ?? $this))){
            if($target->wasLastHitFresh()){
                $target->knockBack($this->motion->x, $this->motion->z);
            }

            $this->channelLightning($target->getPosition(), false);
        }

        $this->setMotion(new Vector3($this->motion->x * -0.01, $this->motion->y * -0.1, $this->motion->z * -0.01));
        $this->playSound(LevelSoundEvent::ITEM_TRIDENT_HIT);
    }

    protected function getBlockImpact(BlockState $block, int $x, int $y, int $z, Vector3 $point) : ?Vector3{
        return $this->getShapedBlockImpact($block, $x, $y, $z, $point);
    }

    protected function onHitBlock(int $x, int $y, int $z, Vector3 $point) : void{
        $this->stuckIn = [$x, $y, $z];
        $this->move($point, $this->yaw, $this->pitch);
        $this->motion = new Vector3(0.0, 0.0, 0.0);
        $this->playSound(LevelSoundEvent::ITEM_TRIDENT_HIT_GROUND);

        if($this->world->getBlock($x, $y, $z)->getName() === BlockIds::LIGHTNING_ROD){
            $this->channelLightning(new Vector3($x + 0.5, $y + 1.0, $z + 0.5), true);
        }

        $packet = SetActorMotionPacket::create($this->id, 0.0, 0.0, 0.0, 0);

        foreach($this->viewers as $viewer){
            $viewer->getNetworkSession()->sendDataPacket($packet);
        }
    }

    private function channelLightning(Vector3 $position, bool $rod) : void{
        if(($this->item?->getEnchantmentLevel(Enchantment::CHANNELING) ?? 0) === 0 || !$this->world->getDimension()->hasWeather()){
            return;
        }

        $x = $position->getFloorX();
        $y = $position->getFloorY();
        $z = $position->getFloorZ();
        $weather = $this->world->getWeather();

        if(!$this->world->canSeeSky($x, $y, $z) || (!$weather->isThundering() && !($rod && $this->world->isRainingAt($x, $y, $z)))){
            return;
        }

        $event = new LightningStrikeEvent($this->world, $position);
        $event->call();

        if(!$event->isCancelled()){
            new LightningBolt($this->world, $event->getPosition());
            $this->playSound(LevelSoundEvent::ITEM_TRIDENT_THUNDER);
        }
    }

    private function playSound(string $sound) : void{
        $this->world->broadcastPacket($this->position->getFloorX(), $this->position->getFloorZ(), LevelSoundEventPacket::create($sound, $this->position->x, $this->position->y, $this->position->z));
    }
}