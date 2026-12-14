<?php

declare(strict_types=1);

namespace raspberry\entity;

use raspberry\math\Vector3;

use raspberry\nbt\tag\CompoundTag;
use raspberry\nbt\tag\ListTag;

use raspberry\network\mcpe\protocol\SetActorDataPacket;
use raspberry\network\mcpe\protocol\types\EntityMetadata;

use raspberry\player\Player;

use function count;
use function max;

abstract class Vehicle extends Entity implements Rideable{
    use PassengerTrait;

    public const float PLAYER_SEAT_LIFT = 1.22001;

    public const float BREAK_DAMAGE = 40.0;

    public const int HURT_TICKS = 10;

    protected float $damage = 0.0;

    protected int $hurtTime = 0;

    protected int $hurtDirection = 1;

    abstract public function createMetadata() : EntityMetadata;

    abstract public function getMotion() : Vector3;

    abstract public function destroy(bool $drop) : void;

    abstract public function getInteractText(Player $player) : string;

    abstract public function interact(Player $player) : void;

    protected function addMobPassenger(Mob $mob) : bool{
        if($this->closed || count($this->passengers) >= $this->getMaxPassengers() || $mob->isClosed() || !$mob->isAlive() || $mob->isStationary() || $mob->getVehicle() !== null ||
            $mob->getWorld() !== $this->world || $mob->hasTautLeash() || ($mob instanceof Rideable && $mob->getDriver() !== null)){
            return false;
        }

        $this->passengers[] = $mob;
        $mob->setVehicle($this);
        $this->refreshPassengerSeats();
        return true;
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

    protected function broadcastMetadata(?Player $except = null) : void{
        $packet = SetActorDataPacket::create($this->id, $this->createMetadata(), 0);

        foreach($this->viewers as $viewer){
            if($viewer !== $except){
                $viewer->getNetworkSession()->sendDataPacket($packet);
            }
        }
    }
}