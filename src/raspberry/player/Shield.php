<?php

declare(strict_types=1);

namespace raspberry\player;

use raspberry\entity\EntityIds;
use raspberry\entity\Living;
use raspberry\entity\Mob;
use raspberry\entity\damage\DamageSource;
use raspberry\entity\projectile\Projectile;

use raspberry\inventory\Inventory;

use raspberry\item\ItemIds;
use raspberry\item\ToolInfo;

use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\PlayerStartItemCooldownPacket;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use function cos;
use function deg2rad;
use function sin;

class Shield{

    private const int AXE_COOLDOWN = 100;

    private Player $player;

    private int $disabledUntil = 0;

    private bool $raised = false;

    public function __construct(Player $player){
        $this->player = $player;
    }

    public function isRaised() : bool{
        return $this->getInventory() !== null;
    }

    public function update() : bool{
        $raised = $this->isRaised();
        $changed = $raised !== $this->raised;
        $this->raised = $raised;
        return $changed;
    }

    private function getInventory() : ?Inventory{
        $player = $this->player;
        if(!$player->isSpawned() || !$player->isAlive() || $player->isClosed() ||
            !$player->getGameMode()->allowsInteraction() || !$player->isSneaking() || $player->isSleeping() ||
            $player->isUsingItem() || $player->getServer()->getCurrentTick() < $this->disabledUntil){
            return null;
        }

        $offhand = $player->getOffHandInventory();
        if($offhand->getItem(0)->getId() === ItemIds::SHIELD){
            return $offhand;
        }

        $mainhand = $player->getInventory();
        return $mainhand->getItemInHand()->getId() === ItemIds::SHIELD ? $mainhand : null;
    }

    public function block(DamageSource $source) : bool{
        $inventory = $this->getInventory();
        if($inventory === null){
            return false;
        }

        $player = $this->player;
        $position = $player->getPosition();
        $attacker = $source->getAttacker();
        $cause = $source->getCause();
        $melee = $cause === DamageSource::CAUSE_ENTITY_ATTACK;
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

        $slot = $inventory === $player->getInventory() ? $player->getInventory()->getHeldSlot() : 0;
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