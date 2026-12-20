<?php

declare(strict_types=1);

namespace raspberry\player;

use raspberry\entity\EntityIds;
use raspberry\entity\Living;
use raspberry\entity\Mob;
use raspberry\entity\damage\DamageSource;
use raspberry\entity\projectile\Projectile;

use raspberry\item\ItemIds;
use raspberry\item\ToolInfo;

use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\PlayerStartItemCooldownPacket;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use function cos;
use function deg2rad;
use function max;
use function sin;

class Shield{

    private const int AXE_COOLDOWN = 100;
    private const int ATTACK_RECOVERY_TICKS = 3;
    private const int OFFHAND_SLOT = -1;
    private const int RAISE_TICKS = 2;

    private Player $player;

    private int $disabledUntil = 0;

    private ?int $slot = null;

    private ?int $changedAt = null;

    private bool $transitioning = false;

    public function __construct(Player $player){
        $this->player = $player;
    }

    public function isRaised() : bool{
        return $this->getSlot() !== null;
    }

    public function isTransitioning() : bool{
        return $this->transitioning;
    }

    public function update() : bool{
        $tick = $this->player->getServer()->getCurrentTick();
        $slot = $this->getSlot();
        $changed = $slot !== $this->slot;
        if($changed){
            $this->slot = $slot;
            $this->changedAt = $tick;
        }

        $age = $this->changedAt === null ? self::RAISE_TICKS : $tick - $this->changedAt;
        // The lower transition is sent on the tick after the blocking flag clears.
        $transitioning = $slot === null ? $age === 1 : $age < self::RAISE_TICKS;
        $changed = $changed || $transitioning !== $this->transitioning;
        $this->transitioning = $transitioning;
        return $changed;
    }

    public function onAttack() : void{
        $this->disabledUntil = max($this->disabledUntil, $this->player->getServer()->getCurrentTick() + self::ATTACK_RECOVERY_TICKS);
    }

    private function getSlot() : ?int{
        $player = $this->player;
        if(!$player->isSpawned() || !$player->isAlive() || $player->isClosed() ||
            !$player->getGameMode()->allowsInteraction() || !$player->isSneaking() || $player->isSleeping() ||
            $player->isUsingItem() || $player->getServer()->getCurrentTick() < $this->disabledUntil){
            return null;
        }

        if($player->getOffHandInventory()->getItem(0)->getId() === ItemIds::SHIELD){
            return self::OFFHAND_SLOT;
        }

        $mainhand = $player->getInventory();
        return $mainhand->getItemInHand()->getId() === ItemIds::SHIELD ? $mainhand->getHeldSlot() : null;
    }

    public function block(DamageSource $source) : bool{
        $slot = $this->getSlot();
        if($slot === null){
            return false;
        }

        $player = $this->player;
        $position = $player->getPosition();
        $attacker = $source->getAttacker();
        $cause = $source->getCause();
        $melee = $cause === DamageSource::CAUSE_ENTITY_ATTACK;

        if($melee && $source->bypassesShield()){
            return false;
        }

        $blast = $cause === DamageSource::CAUSE_BLOCK_EXPLOSION || $cause === DamageSource::CAUSE_ENTITY_EXPLOSION;
        $dx = 0.0;
        $dz = 0.0;

        if(!$blast){
            if((!$melee && $cause !== DamageSource::CAUSE_PROJECTILE) || $attacker === null || $attacker->getWorld() !== $player->getWorld()){
                return false;
            }

            $from = $attacker->getPosition();
            $dx = $from->x - $position->x;
            $dz = $from->z - $position->z;
            if($attacker instanceof Projectile){
                $motion = $attacker->getMotion();
                $dx = -$motion->x;
                $dz = -$motion->z;
            }

            $yaw = deg2rad($player->getYaw());
            if($dz * cos($yaw) - $dx * sin($yaw) <= 1.0e-7){
                return false;
            }
        }

        $inventory = $slot === self::OFFHAND_SLOT ? $player->getOffHandInventory() : $player->getInventory();
        $slot = $slot === self::OFFHAND_SLOT ? 0 : $slot;
        $shield = $inventory->getItem($slot);
        $worn = $player->wearItem($shield, (int) $source->getAmount() + 1);
        if($worn !== $shield){
            $inventory->setItem($slot, $worn);
        }

        if($source->bypassesShield()){
            return false;
        }

        $source->setBlocked(true);
        $sound = LevelSoundEventPacket::create(LevelSoundEvent::ITEM_SHIELD_BLOCK, $position->x, $position->y + $player->getHeight() / 2, $position->z);
        $sound->entityType = EntityIds::PLAYER;
        $sound->entityUniqueId = $player->getId();
        $player->getWorld()->broadcastPacket($position->getFloorX(), $position->getFloorZ(), $sound);

        if($melee && $attacker instanceof Living){
            $attacker->knockBack($dx, $dz);
            $held = match(true){
                $attacker instanceof Player => $attacker->getInventory()->getItemInHand(),
                $attacker instanceof Mob => $attacker->getHeldItem(),
                default => null
            };

            if($held !== null && ToolInfo::getType($held->getId()) === "axe"){
                $this->disabledUntil = $player->getServer()->getCurrentTick() + self::AXE_COOLDOWN;
                $player->getNetworkSession()->sendDataPacket(PlayerStartItemCooldownPacket::create("shield", self::AXE_COOLDOWN));
            }
        }

        return true;
    }
}