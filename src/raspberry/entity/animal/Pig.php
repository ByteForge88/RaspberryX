<?php

declare(strict_types=1);

namespace raspberry\entity\animal;

use raspberry\entity\EntityIds;
use raspberry\entity\PassengerTrait;
use raspberry\entity\Rideable;
use raspberry\entity\ai\Behavior;

use raspberry\item\Item;
use raspberry\item\ItemIds;

use raspberry\math\Vector3;

use raspberry\nbt\tag\CompoundTag;

use raspberry\network\mcpe\protocol\types\EntityMetadata;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use raspberry\player\LegacyAchievements;
use raspberry\player\Player;

use raspberry\world\World;

class Pig extends Animal implements Rideable{
    use ClimateVariantTrait;
    use PassengerTrait{
        canBoard as private canBoardRider;
    }

    private const float SEAT_Y = 0.63;
    /** the server tracks the rider's feet below the seat used in actor metadata */
    private const float RIDER_Y_OFFSET = -0.4;
    private const int BOOST_TICKS = 60;
    /** the movement worker squares its ground acceleration input */
    private const float BOOST_SPEED = 1.748;

    private bool $saddled = false;

    private int $boostUntil = 0;

    public function __construct(World $world, Vector3 $position, float $yaw = 0.0){
        parent::__construct($world, $position, $yaw);
        $this->pickVariant();
    }

    public function getNetworkTypeId() : string{
        return EntityIds::PIG;
    }

    protected function getBaseWidth() : float{
        return 0.9;
    }

    protected function getBaseHeight() : float{
        return 0.9;
    }

    protected function getDefaultMaxHealth() : float{
        return 10.0;
    }

    protected function getDefaultMovementSpeed() : float{
        return 0.25;
    }

    protected function getAiFlags() : int{
        return self::AI_AVOID_WATER;
    }

    public function getBreedItems() : array{
        return [ItemIds::CARROT, ItemIds::BEETROOT, ItemIds::POTATO];
    }

    public function getBehaviors() : array{
        return [
            Behavior::float(2),
            Behavior::panic(3, 1.25),
            Behavior::breed(4, 1.0),
            Behavior::tempt(5, 1.2, [ItemIds::POTATO, ItemIds::CARROT, ItemIds::BEETROOT, ItemIds::CARROT_ON_A_STICK]),
            Behavior::followParent(6, 1.1),
            Behavior::randomStroll(7, 1.0),
            Behavior::lookAtPlayer(8),
            Behavior::randomLookAround(9)
        ];
    }

    public function isSaddled() : bool{
        return $this->saddled;
    }

    public function setSaddled(bool $saddled) : void{
        if($this->saddled === $saddled){
            return;
        }

        $this->saddled = $saddled;

        if(!$saddled){
            $this->removePassengers(true);
            $this->boostUntil = 0;
        }

        $this->sendMetadata();
    }

    public function createMetadata() : EntityMetadata{
        $metadata = parent::createMetadata();
        $metadata->setFlag(EntityMetadata::FLAG_SADDLED, $this->saddled);
        return $metadata;
    }

    public function getSeat(Player $rider) : Vector3{
        return new Vector3(0.0, self::SEAT_Y, 0.0);
    }

    protected function getPlayerRidingYOffset(Player $rider) : float{
        return self::RIDER_Y_OFFSET;
    }

    public function canBoard(Player $player) : bool{
        return $this->saddled && !$this->baby && $this->isAlive() && $this->getVehicle() === null &&
            $player->isAlive() && !$player->isSneaking() && $player->getGameMode()->allowsInteraction() && $this->canBoardRider($player);
    }

    private function canBeUnsaddled(Player $player) : bool{
        return $this->saddled && $this->passengers === [] && !$player->isSneaking();
    }

    public function getInteractText(Player $player) : string{
        $held = $player->getInventory()->getItemInHand()->getId();

        if(!$this->baby && !$this->saddled && $held === ItemIds::SADDLE){
            return "action.interact.saddle";
        }

        if($this->canBeUnsaddled($player) && $held === ItemIds::SHEARS){
            return "action.interact.removesaddle";
        }

        $text = parent::getInteractText($player);
        return $text !== "" ? $text : ($this->canBoard($player) ? "action.interact.ride.horse" : "");
    }

    public function onInteract(Player $player) : bool{
        $held = $player->getInventory()->getItemInHand()->getId();

        if(!$this->baby && !$this->saddled && $held === ItemIds::SADDLE){
            $this->setSaddled(true);
            self::useUpHeld($player);
            $this->playSound(LevelSoundEvent::SADDLE);
            return true;
        }

        if($this->canBeUnsaddled($player) && $held === ItemIds::SHEARS){
            $this->setSaddled(false);

            if(!$player->getGameMode()->hasInstantBuild()){
                $player->wearHeld(1);
            }

            $this->world->dropItem($this->position, new Item(ItemIds::SADDLE));
            $this->playSound(LevelSoundEvent::UNSADDLE);
            return true;
        }

        return parent::onInteract($player) || $this->addPassenger($player);
    }

    public function boost(Player $player) : bool{
        $inventory = $player->getInventory();
        $held = $inventory->getItemInHand();
        $tick = $this->world->getCurrentTick();

        if($this->getDriver() !== $player || $held->getId() !== ItemIds::CARROT_ON_A_STICK || $this->boostUntil > $tick){
            return false;
        }

        $this->boostUntil = $tick + self::BOOST_TICKS;
        $this->playSound(LevelSoundEvent::BOOST);

        if(!$player->getGameMode()->hasInstantBuild()){
            $worn = $player->wearItem($held, 2);
            $inventory->setItemInHand($worn->isNull() ? new Item(ItemIds::FISHING_ROD) : $worn);
        }

        return true;
    }

    public function tick(int $currentTick) : void{
        parent::tick($currentTick);
        $this->dropLostPassengers();
        $rider = $this->getDriver();

        if($rider !== null && !$rider->getGameMode()->allowsInteraction()){
            $this->removePassenger($rider);
            $rider = null;
        }

        $speed = 0.0;

        if($rider !== null && $rider->getInventory()->getItemInHand()->getId() === ItemIds::CARROT_ON_A_STICK){
            $speed = $this->boostUntil > $currentTick ? self::BOOST_SPEED : 1.0;
        }

        $this->world->getMobEngine()->setRider($this, $rider, $speed);
    }

    public function onEngineMove(float $x, float $y, float $z, float $yaw, float $headYaw, float $pitch, int $state) : void{
        parent::onEngineMove($x, $y, $z, $yaw, $headYaw, $pitch, $state);
        $this->updatePassengers();
    }

    /**
     * @internal
     */
    public function onEngineEvent(int $kind, float $value, int $x, int $y, int $z, int $other) : void{
        if(($kind === self::EVENT_FALL || $kind === self::EVENT_LAND) && $value > 5){
            $this->getDriver()?->awardAchievement(LegacyAchievements::FLY_PIG);
        }

        parent::onEngineEvent($kind, $value, $x, $y, $z, $other);
    }

    protected function onDeath() : void{
        $this->removePassengers(true);
        parent::onDeath();
    }

    public function close() : void{
        if(!$this->closed){
            $this->removePassengers(true);
        }

        parent::close();
    }

    protected function getDrops(int $looting) : array{
        $drops = [new Item($this->isOnFire() ? ItemIds::COOKED_PORKCHOP : ItemIds::PORKCHOP, self::lootCount(1, 3, $looting))];

        if($this->saddled){
            $drops[] = new Item(ItemIds::SADDLE);
        }

        return $drops;
    }

    public function save() : ?CompoundTag{
        $tag = $this->saveVariant(parent::save());
        $tag?->setByte("Saddled", $this->saddled ? 1 : 0);
        return $tag;
    }

    public function load(CompoundTag $tag) : void{
        parent::load($tag);
        $this->loadVariant($tag);
        $this->saddled = $tag->getByte("Saddled", 0) === 1;
    }
}