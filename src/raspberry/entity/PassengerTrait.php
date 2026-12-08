<?php

declare(strict_types=1);

namespace raspberry\entity;

use raspberry\block\BlockCollision;

use raspberry\entity\monster\Skeleton;
use raspberry\entity\monster\Zombie;

use raspberry\math\Vector3;

use raspberry\network\mcpe\protocol\SetActorLinkPacket;

use raspberry\player\Player;

use raspberry\world\World;

use function array_search;
use function array_unshift;
use function array_values;
use function cos;
use function count;
use function deg2rad;
use function floor;
use function sin;

trait PassengerTrait{

    /** @var list<Player|Mob> */
    protected array $passengers = [];

    abstract public function getSeat(Player $rider) : Vector3;

    protected function getPlayerRidingYOffset(Player $rider) : float{
        return 0.0;
    }

    public function getMobSeat(Mob $rider) : Vector3{
        return Vector3::zero();
    }

    public function getMobSeatRotationOffset(Mob $rider) : float{
        return $this->getRiderRotationOffset();
    }

    protected function getMobRidingYOffset(Mob $rider) : float{
        return $rider instanceof Zombie || $rider instanceof Skeleton ? -0.5 : 0.0;
    }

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

    public function removeMobPassenger(Mob $mob, bool $immediate = false) : void{
        $this->detachPassenger($mob, $immediate);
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
            $offset = $passenger instanceof Mob ? $this->getMobRidingYOffset($passenger) : $this->getPlayerRidingYOffset($passenger);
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
