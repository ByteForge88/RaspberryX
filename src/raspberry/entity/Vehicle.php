<?php

declare(strict_types=1);

namespace raspberry\entity;

use raspberry\block\BlockCollision;

use raspberry\entity\monster\Skeleton;
use raspberry\entity\monster\Zombie;

use raspberry\math\Vector3;

use raspberry\nbt\tag\CompoundTag;
use raspberry\nbt\tag\ListTag;

use raspberry\network\mcpe\protocol\SetActorDataPacket;
use raspberry\network\mcpe\protocol\SetActorLinkPacket;
use raspberry\network\mcpe\protocol\types\EntityMetadata;

use raspberry\player\Player;

use raspberry\world\World;

use function array_search;
use function array_unshift;
use function array_values;
use function cos;
use function count;
use function deg2rad;
use function floor;
use function max;
use function sin;

abstract class Vehicle extends Entity{

    public const float PLAYER_SEAT_LIFT = 1.22001;

    public const float BREAK_DAMAGE = 40.0;

    public const int HURT_TICKS = 10;

    /** @var list<Player|Mob> */
    protected array $passengers = [];

    protected float $damage = 0.0;

    protected int $hurtTime = 0;

    protected int $hurtDirection = 1;

    abstract public function createMetadata() : EntityMetadata;

    abstract public function getMotion() : Vector3;

    abstract public function getSeat(Player $rider) : Vector3;

    public function getMobSeat(Mob $rider) : Vector3{
        return Vector3::zero();
    }

    public function getMobSeatRotationOffset(Mob $rider) : float{
        return $this->getRiderRotationOffset();
    }

    protected function getMobRidingYOffset(Mob $rider) : float{
        return $rider instanceof Zombie || $rider instanceof Skeleton ? -0.5 : 0.0;
    }

    abstract public function destroy(bool $drop) : void;

    abstract public function getInteractText(Player $player) : string;

    abstract public function interact(Player $player) : void;

    public function getMaxPassengers() : int{
        return 1;
    }

    public function getRiderRotationLock() : ?float{
        return null;
    }

    public function getRiderRotationOffset() : float{
        return 0.0;
    }

    /**
     * @return list<Player|Mob>
     */
    public function getPassengers() : array{
        return $this->passengers;
    }

    public function getDriver() : ?Player{
        $rider = $this->passengers[0] ?? null;
        return $rider instanceof Player ? $rider : null;
    }

    public function canBoard(Player $player) : bool{
        return !$this->closed && count($this->passengers) < $this->getMaxPassengers() && $player->getVehicle() === null && $player->getWorld() === $this->world;
    }

    public function addPassenger(Player $player) : bool{
        if(!$this->canBoard($player)){
            return false;
        }

        if(($this->passengers[0] ?? null) instanceof Mob){
            array_unshift($this->passengers, $player);
        }else{
            $this->passengers[] = $player;
        }

        $player->setVehicle($this);
        $this->refreshPassengerSeats();
        return true;
    }

    public function removePassenger(Player $player, ?Vector3 $at = null, bool $immediate = false) : void{
        if(!$this->detachPassenger($player, $immediate)){
            return;
        }

        if(!$player->isClosed() && $player->isAlive()){
            $player->teleport($this->findDismountSpot($at));
        }
    }

    protected function addMobPassenger(Mob $mob) : bool{
        if($this->closed || count($this->passengers) >= $this->getMaxPassengers() || $mob->isClosed() || !$mob->isAlive() || $mob->getVehicle() !== null ||
            $mob->getWorld() !== $this->world || $mob->hasTautLeash()){
            return false;
        }

        $this->passengers[] = $mob;
        $mob->setVehicle($this);
        $this->refreshPassengerSeats();
        return true;
    }

    public function removeMobPassenger(Mob $mob, bool $immediate = false) : void{
        $this->detachPassenger($mob, $immediate);
    }

    protected function loadMobPassengers(CompoundTag $tag) : void{
        foreach($tag->getListTag("Passengers")?->getValue() ?? [] as $passenger){
            if($passenger instanceof CompoundTag && EntityFactory::isRegistered($passenger->getString("identifier", ""))){
                $mob = EntityFactory::load($this->world, $passenger);

                if($mob instanceof Mob){
                    $this->addMobPassenger($mob);
                }
            }
        }
    }

    protected function saveMobPassengers(CompoundTag $tag) : void{
        $passengers = new ListTag();

        foreach($this->passengers as $passenger){
            if($passenger instanceof Mob && ($saved = $passenger->save()) !== null){
                $passengers->push($saved);
            }
        }

        if($passengers->count() > 0){
            $tag->setTag("Passengers", $passengers);
        }
    }

    private function detachPassenger(Player|Mob $rider, bool $immediate) : bool{
        $index = array_search($rider, $this->passengers, true);

        if($index === false){
            return false;
        }

        unset($this->passengers[$index]);
        $this->passengers = array_values($this->passengers);

        if($rider instanceof Mob && !$rider->isClosed() && $rider->isAlive() && $rider->getWorld() === $this->world){
            $offset = $this->getMobRidingYOffset($rider);

            if($offset !== 0.0){
                $rider->setPosition($rider->getPosition()->add(0, -$offset, 0));
            }
        }

        $rider->setVehicle(null);
        $this->sendPassengerLink($rider, SetActorLinkPacket::TYPE_REMOVE, $immediate);
        $this->refreshPassengerSeats();
        return true;
    }

    private function refreshPassengerSeats() : void{
        $this->updatePassengers();

        foreach($this->passengers as $seat => $rider){
            if($rider instanceof Mob){
                $rider->sendMetadata();
            }else{
                $rider->getNetworkSession()->sendOwnMetadata();

                foreach($rider->getViewers() as $viewer){
                    $viewer->getNetworkSession()->sendHumanMetadata($rider);
                }
            }

            $this->sendPassengerLink($rider, $seat === 0 ? SetActorLinkPacket::TYPE_RIDER : SetActorLinkPacket::TYPE_PASSENGER);
        }
    }

    public function removePassengers(bool $immediate = false) : void{
        foreach($this->passengers as $passenger){
            if($passenger instanceof Player){
                $this->removePassenger($passenger, null, $immediate);
            }else{
                $this->removeMobPassenger($passenger, $immediate);
            }
        }
    }

    public function sendLinksTo(Player $viewer) : void{
        foreach($this->passengers as $seat => $rider){
            if($rider === $viewer || isset($rider->getViewers()[$viewer->getId()])){
                $viewer->getNetworkSession()->sendDataPacket(
                    SetActorLinkPacket::create(
                        $this->id,
                        $rider->getId(),
                        $seat === 0 ? SetActorLinkPacket::TYPE_RIDER : SetActorLinkPacket::TYPE_PASSENGER,
                        false,
                        true
                    )
                );
            }
        }
    }

    public function hurt(float $amount, ?Player $attacker = null) : void{
        if($this->closed){
            return;
        }

        $this->hurtDirection = -$this->hurtDirection;
        $this->hurtTime = self::HURT_TICKS;
        $this->damage += $amount * 10;
        $creative = $attacker !== null && $attacker->getGameMode()->hasInstantBuild();

        if($creative || $this->damage > self::BREAK_DAMAGE){
            $this->destroy(!$creative);
            return;
        }

        $this->broadcastMetadata();
    }

    public function hurtByExplosion(float $amount) : void{
        $this->hurt($amount);
    }

    public function close() : void{
        if(!$this->closed){
            $this->removePassengers(true);
        }

        parent::close();
    }

    protected function recover() : bool{
        $changed = false;

        if($this->hurtTime > 0){
            --$this->hurtTime;
            $changed = true;
        }

        if($this->damage > 0){
            $this->damage = max(0.0, $this->damage - 1);
            $changed = true;
        }

        return $changed;
    }

    protected function dropLostPassengers() : void{
        foreach($this->passengers as $passenger){
            if($passenger->isClosed() || !$passenger->isAlive() || $passenger->getWorld() !== $this->world){
                $this->detachPassenger($passenger, true);
            }
        }
    }

    protected function updatePassengers() : void{
        $yaw = deg2rad($this->yaw);

        foreach($this->passengers as $passenger){
            if($passenger->isClosed() || !$passenger->isAlive() || $passenger->getWorld() !== $this->world){
                continue;
            }

            $seat = $passenger instanceof Player ? $this->getSeat($passenger) : $this->getMobSeat($passenger);
            $offset = $passenger instanceof Mob ? $this->getMobRidingYOffset($passenger) : 0.0;
            $passenger->setPosition(new Vector3(
                $this->position->x + $seat->x * cos($yaw),
                $this->position->y + $seat->y + $this->getNetworkOffset() + $offset,
                $this->position->z + $seat->x * sin($yaw)
            ));
            if($passenger instanceof Player){
                $passenger->onVehicleMoved();
            }
        }
    }

    protected function findDismountSpot(?Vector3 $at) : Vector3{
        if($at !== null && $at->distanceSquared($this->position) <= 9.0 && !self::spaceBlocked($this->world, $at)){
            return $at;
        }

        $yaw = deg2rad($this->yaw);

        foreach([1, -1] as $side){
            $spot = new Vector3($this->position->x - sin($yaw) * $side * 1.2, $this->position->y, $this->position->z + cos($yaw) * $side * 1.2);

            if(!self::spaceBlocked($this->world, $spot) && self::spaceBlocked($this->world, $spot->add(0, -1, 0))){
                return $spot;
            }
        }

        return $this->position->add(0, $this->getHeight(), 0);
    }

    protected function sendLink(Player $rider, int $type, bool $immediate = false) : void{
        $packet = SetActorLinkPacket::create($this->id, $rider->getId(), $type, $immediate, true);
        $rider->getNetworkSession()->sendDataPacket($packet);
        $this->sendLinkToViewers($rider, $packet);
    }

    private function sendPassengerLink(Player|Mob $rider, int $type, bool $immediate = false) : void{
        if($rider instanceof Player){
            $this->sendLink($rider, $type, $immediate);
            return;
        }

        $this->sendLinkToViewers($rider, SetActorLinkPacket::create($this->id, $rider->getId(), $type, $immediate, true));
    }

    private function sendLinkToViewers(Player|Mob $rider, SetActorLinkPacket $packet) : void{
        foreach($this->viewers as $viewer){
            if($viewer !== $rider && isset($rider->getViewers()[$viewer->getId()])){
                $viewer->getNetworkSession()->sendDataPacket($packet);
            }
        }
    }

    protected function broadcastMetadata(?Player $except = null) : void{
        $packet = SetActorDataPacket::create($this->id, $this->createMetadata(), 0);

        foreach($this->viewers as $viewer){
            if($viewer !== $except){
                $viewer->getNetworkSession()->sendDataPacket($packet);
            }
        }
    }

    protected static function spaceBlocked(World $world, Vector3 $at) : bool{
        $x = $at->getFloorX();
        $z = $at->getFloorZ();

        for($y = (int) floor($at->y); $y <= (int) floor($at->y + 1.8); ++$y){
            if(!$world->isChunkLoaded($x >> 4, $z >> 4) || BlockCollision::isSolid($world->getBlock($x, $y, $z))){
                return true;
            }
        }

        return false;
    }
}