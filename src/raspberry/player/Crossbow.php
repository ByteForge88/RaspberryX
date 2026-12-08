<?php

declare(strict_types=1);

namespace raspberry\player;

use raspberry\entity\projectile\Arrow;
use raspberry\entity\projectile\FireworkRocket;
use raspberry\entity\projectile\Projectile;

use raspberry\event\entity\EntityShootBowEvent;

use raspberry\inventory\Inventory;

use raspberry\item\Item;
use raspberry\item\ItemIds;
use raspberry\item\ItemSerializer;
use raspberry\item\enchantment\Enchantment;

use raspberry\nbt\NbtException;

use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use function array_any;
use function min;

final class Crossbow{

    private const string CHARGED_ITEM = "chargedItem";

    private function __construct(){
    }

    public static function getChargeTicks(Item $crossbow) : int{
        return 25 - 5 * min(3, $crossbow->getEnchantmentLevel(Enchantment::QUICK_CHARGE));
    }

    public static function getChargedItem(Item $crossbow) : ?Item{
        try{
            $tag = $crossbow->getExtraTags()->getCompoundTag(self::CHARGED_ITEM);
            $ammo = $tag === null ? null : ItemSerializer::deserialize($tag);
        }catch(NbtException){
            return null;
        }

        return $ammo !== null && self::isAmmo($ammo) ? $ammo : null;
    }

    /** @return array{Inventory, int}|null */
    public static function findAmmo(Player $player) : ?array{
        $offHand = $player->getOffHandInventory();

        if(self::isAmmo($offHand->getItem(0))){
            return [$offHand, 0];
        }

        $inventory = $player->getInventory();

        for($slot = 0; $slot < $inventory->getSize(); ++$slot){
            if($inventory->getItem($slot)->getId() === ItemIds::ARROW){
                return [$inventory, $slot];
            }
        }

        return null;
    }

    private static function isAmmo(Item $item) : bool{
        return !$item->isNull() && ($item->getId() === ItemIds::ARROW || $item->getId() === ItemIds::FIREWORK_ROCKET);
    }

    public static function load(Player $player, Item $crossbow) : void{
        $found = self::findAmmo($player);
        $creative = $player->getGameMode()->hasInstantBuild();

        if($found === null && !$creative){
            return;
        }

        $ammo = $found === null ? new Item(ItemIds::ARROW) : $found[0]->getItem($found[1]);
        $shots = $crossbow->getEnchantmentLevel(Enchantment::MULTISHOT) > 0 ? 3 : 1;
        $crossbow->getExtraTags()->setTag(self::CHARGED_ITEM, ItemSerializer::serialize((clone $ammo)->setCount($shots)));

        if($found !== null && !$creative){
            [$inventory, $slot] = $found;
            $inventory->setItem($slot, $ammo->getCount() > 1 ? $ammo->setCount($ammo->getCount() - 1) : Item::air());
        }

        $player->getInventory()->setItemInHand($crossbow);
        self::playSound($player, $crossbow->getEnchantmentLevel(Enchantment::QUICK_CHARGE) > 0 ? LevelSoundEvent::CROSSBOW_QUICK_CHARGE_END : LevelSoundEvent::CROSSBOW_LOADING_END);
    }

    public static function shoot(Player $player, Item $crossbow, Item $ammo) : void{
        $mode = $player->getGameMode();
        $creative = $mode->hasInstantBuild();
        $rocket = $ammo->getId() === ItemIds::FIREWORK_ROCKET;
        $shots = $ammo->getCount() === 3 ? 3 : 1;
        $angles = $shots === 3 ? [0.0, -10.0, 10.0] : [0.0];
        $eyes = $player->getEyePosition();
        $world = $player->getWorld();
        $inventory = $player->getInventory();
        $slot = $inventory->getHeldSlot();
        $projectiles = [];
        $allowed = true;

        foreach($angles as $angle){
            $yaw = $player->getYaw() + $angle;
            $pitch = $player->getPitch();

            if($rocket){
                $projectile = new FireworkRocket($world, $eyes, $player, $ammo, $yaw, $pitch, spawn: false);
            }else{
                $motion = Projectile::aimFromRotation($yaw, $pitch, 3.15, 1.0);
                $projectile = new Arrow($world, $eyes, $motion, $player, $creative || $angle !== 0.0 ? Arrow::PICKUP_CREATIVE : Arrow::PICKUP_ANY, spawn: false);
                $projectile->setCrossbowShot($crossbow->getEnchantmentLevel(Enchantment::PIERCING));

                if($ammo->getMeta() > 0){
                    $projectile->setPotion($ammo->getMeta() - 1, allowWater: true);
                }
            }

            $projectiles[] = $projectile;

            if(!EntityShootBowEvent::canShoot($player, $crossbow, $projectile, 1.0)){
                $allowed = false;
                break;
            }
        }

        if(!$allowed || $player->isClosed() || $player->isDead() || $player->getWorld() !== $world || $player->getGameMode() !== $mode ||
            $world->isClosed() || $inventory->getHeldSlot() !== $slot || !$crossbow->equals($inventory->getItemInHand()) ||
            array_any($projectiles, static fn(Arrow|FireworkRocket $projectile) : bool => $projectile->isClosed() || $projectile->getWorld() !== $world)){
            foreach($projectiles as $projectile){
                $projectile->close();
            }

            $player->getNetworkSession()->resendHeldItem();
            return;
        }

        foreach($projectiles as $projectile){
            $projectile->spawn();
        }

        $crossbow->getExtraTags()->removeTag(self::CHARGED_ITEM);
        $inventory->setItemInHand($creative ? $crossbow : $player->wearItem($crossbow, $shots * ($rocket ? 3 : 1)));
        self::playSound($player, LevelSoundEvent::CROSSBOW_SHOOT);
    }

    public static function playSound(Player $player, string $sound) : void{
        $position = $player->getPosition();
        $player->getWorld()->broadcastPacket($position->getFloorX(), $position->getFloorZ(), LevelSoundEventPacket::create($sound, $position->x, $position->y + 0.9, $position->z));
    }
}
