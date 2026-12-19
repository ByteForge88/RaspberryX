<?php

declare(strict_types=1);

namespace raspberry\player;

use raspberry\block\BlockCollision;

use raspberry\entity\EntityIds;
use raspberry\entity\animal\Pig;
use raspberry\entity\effect\Effect;
use raspberry\entity\effect\EffectInstance;
use raspberry\entity\object\ThrownPotion;
use raspberry\entity\projectile\Arrow;
use raspberry\entity\projectile\Egg;
use raspberry\entity\projectile\EnderPearl;
use raspberry\entity\projectile\ExperienceBottle;
use raspberry\entity\projectile\FireworkRocket;
use raspberry\entity\projectile\FishingHook;
use raspberry\entity\projectile\Projectile;
use raspberry\entity\projectile\Snowball;
use raspberry\entity\projectile\Throwable;
use raspberry\entity\projectile\WindCharge;
use raspberry\entity\projectile\ThrownTrident;

use raspberry\event\entity\EntityShootBowEvent;
use raspberry\event\entity\ProjectileLaunchEvent;
use raspberry\event\player\PlayerInteractEvent;
use raspberry\event\player\PlayerItemUseEvent;
use raspberry\event\player\PlayerItemConsumeEvent;

use raspberry\inventory\ArmorInventory;
use raspberry\inventory\Inventory;

use raspberry\item\Food;
use raspberry\item\Item;
use raspberry\item\ItemIds;
use raspberry\item\Potion;
use raspberry\item\ToolInfo;
use raspberry\item\enchantment\Enchantment;

use raspberry\math\Facing;
use raspberry\math\Vector3;

use raspberry\network\mcpe\protocol\CompletedUsingItemPacket;
use raspberry\network\mcpe\protocol\AnimatePacket;
use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\PlayerStartItemCooldownPacket;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;
use raspberry\network\mcpe\protocol\types\MovementEffectType;
use raspberry\network\mcpe\protocol\types\inventory\UseItemData;

use raspberry\world\Chunk;
use raspberry\world\biome\ClimateVariant;

use JsonException;

use function cos;
use function deg2rad;
use function floor;
use function intdiv;
use function is_finite;
use function max;
use function min;
use function mt_getrandmax;
use function mt_rand;
use function sin;

class ItemUser{

    public const int RELEASE = 0;
    public const int CONSUME = 1;

    /** how long drinking a potion or milk takes */
    private const int DRINK_TICKS = 32;

    private const int FIRST_BITE_TICKS = 8;
    private const int BITE_INTERVAL = 4;

    /** the client and server clocks drift a little */
    private const int TICK_TOLERANCE = 4;

    private const float THROW_SPEED = 0.5;

    /** a bow is held drawn for as long as the player likes */
    private const int BOW_TICKS = 72000;

    private const int SPYGLASS_TICKS = 72000;

    private const int TRIDENT_CHARGE_TICKS = 10;
    private const int RIPTIDE_TICKS = 20;

    /** an ominous bottle gives bad omen for 100 minutes */
    private const int BAD_OMEN_TICKS = 120000;

    private const int CHORUS_RANGE = 8;
    private const int CHORUS_TRIES = 16;

    private const string PEARL_COOLDOWN = "ender_pearl";
    private const int PEARL_COOLDOWN_TICKS = 20;
    private const string WIND_CHARGE_COOLDOWN = "wind_charge";
    private const int WIND_CHARGE_COOLDOWN_TICKS = 10;

    private const int HORN_USE_TICKS = 20;
    private const int HORN_COOLDOWN_TICKS = 140;

    /** goat horn meta => sound */
    private const array HORN_SOUNDS = [
        LevelSoundEvent::HORN_CALL0,
        LevelSoundEvent::HORN_CALL1,
        LevelSoundEvent::HORN_CALL2,
        LevelSoundEvent::HORN_CALL3,
        LevelSoundEvent::HORN_CALL4,
        LevelSoundEvent::HORN_CALL5,
        LevelSoundEvent::HORN_CALL6,
        LevelSoundEvent::HORN_CALL7
    ];

    /** suspicious stew meta => effect, ticks */
    private const array STEW_EFFECTS = [
        0 => [Effect::NIGHT_VISION, 100], //poppy
        1 => [Effect::JUMP_BOOST, 100], //cornflower
        2 => [Effect::WEAKNESS, 140], //tulips
        3 => [Effect::BLINDNESS, 220], //azure bluet
        4 => [Effect::POISON, 220], //lily of the valley
        5 => [Effect::SATURATION, 7], //dandelion
        6 => [Effect::SATURATION, 7], //blue orchid
        7 => [Effect::FIRE_RESISTANCE, 60], //allium
        8 => [Effect::REGENERATION, 140], //oxeye daisy
        9 => [Effect::WITHER, 140], //wither rose
        10 => [Effect::NIGHT_VISION, 100], //torchflower
        11 => [Effect::BLINDNESS, 220], //open eyeblossom
        12 => [Effect::NAUSEA, 140] //closed eyeblossom
    ];

    private Player $player;

    /** @var array{int, string, int, int}|null */
    private ?array $using = null;

    private ?Item $consuming = null;

    private ?Item $chargedTrident = null;

    private ?Item $chargingCrossbow = null;

    private int $riptideTicks = 0;

    private ?Vector3 $riptideMotion = null;

    /** @var array<string, int> */
    private array $cooldowns = [];

    public function __construct(Player $player){
        $this->player = $player;
    }

    public function isUsing() : bool{
        return $this->using !== null;
    }

    public function isRiptiding() : bool{
        return $this->riptideTicks > 0;
    }

    public function tick() : void{
        if($this->riptideTicks > 0 && --$this->riptideTicks === 0){
            $this->stopRiptide();
        }

        $using = $this->using;

        if($using !== null && $this->consuming !== null){
            [$slot, $id, $started, $duration] = $using;
            $inventory = $this->player->getInventory();
            $elapsed = $this->getTick() - $started;

            if($inventory->getHeldSlot() !== $slot || !$this->consuming->equals($inventory->getItemInHand(), false) || !$this->player->getGameMode()->allowsInteraction()){
                $this->cancelUse();
            }elseif($elapsed >= self::FIRST_BITE_TICKS && $elapsed < $duration && $elapsed % self::BITE_INTERVAL === 0){
                $sound = match($id){
                    ItemIds::MILK_BUCKET => LevelSoundEvent::DRINK_MILK,
                    ItemIds::HONEY_BOTTLE => LevelSoundEvent::DRINK_HONEY,
                    ItemIds::POTION, ItemIds::OMINOUS_BOTTLE => LevelSoundEvent::DRINK,
                    default => LevelSoundEvent::EAT
                };
                $player = $this->player;
                $position = $player->getPosition();
                $packet = LevelSoundEventPacket::create($sound, $position->x, $position->y, $position->z);
                $packet->entityType = EntityIds::PLAYER;
                $packet->entityUniqueId = $player->getId();
                $player->getNetworkSession()->sendDataPacket($packet);
                $player->getWorld()->broadcastPacket($position->getFloorX(), $position->getFloorZ(), $packet, $player);
            }

            return;
        }

        if($using !== null && $using[1] === ItemIds::CROSSBOW){
            [$slot, , $started, $duration] = $using;
            $elapsed = $this->getTick() - $started;

            if(!$this->isHoldingCrossbow($slot, $this->chargingCrossbow)){
                $this->cancelUse();
            }elseif($elapsed >= $duration){
                $this->release(self::RELEASE);
            }elseif($elapsed === intdiv($duration, 2)){
                $quick = ($this->chargingCrossbow?->getEnchantmentLevel(Enchantment::QUICK_CHARGE) ?? 0) > 0;
                Crossbow::playSound($this->player, $quick ? LevelSoundEvent::CROSSBOW_QUICK_CHARGE_MIDDLE : LevelSoundEvent::CROSSBOW_LOADING_MIDDLE);
            }

            return;
        }

        if($using !== null && ($using[1] === ItemIds::GOAT_HORN || $using[1] === ItemIds::SPYGLASS)){
            $inventory = $this->player->getInventory();

            if($this->getTick() - $using[2] >= $using[3] || $inventory->getHeldSlot() !== $using[0] ||
                $inventory->getItemInHand()->getId() !== $using[1] || !$this->player->getGameMode()->allowsInteraction()){
                $this->cancelUse();
            }
        }
    }

    /**
     * Stops the active item use without firing or consuming the held item.
     */
    public function cancelUse() : void{
        $this->consuming = null;
        $this->chargedTrident = null;
        $this->chargingCrossbow = null;

        if($this->using !== null){
            $this->using = null;
            $this->player->onUsingItemChanged();
        }
    }

    public function stopRiptide() : void{
        if($this->riptideMotion !== null){
            $this->riptideTicks = 0;
            $this->riptideMotion = null;
            $this->player->onUsingItemChanged();
        }
    }

    public function onRiptideMove(Vector3 $from) : void{
        $motion = $this->riptideMotion;
        $player = $this->player;

        if($motion === null || $player->isDead() || !$player->getGameMode()->allowsInteraction()){
            return;
        }

        $inventory = $player->getInventory();
        $slot = $inventory->getHeldSlot();
        $weapon = $inventory->getItemInHand();
        $hits = Riptide::strike($player, $weapon, $from);

        if($this->riptideMotion !== $motion){
            return;
        }

        if($hits === 0){
            $position = $player->getPosition();

            if(!$position->equals($from)){
                $drag = $player->isInWater() ? 0.8 : 0.91;
                $this->riptideMotion = new Vector3(($position->x - $from->x) * $drag, ($position->y - $from->y) * $drag, ($position->z - $from->z) * $drag);
            }

            return;
        }

        $this->stopRiptide();

        if($player->isDead()){
            return;
        }

        $recoil = (-0.2) ** $hits;
        $player->setMotion(new Vector3($motion->x * $recoil, $motion->y * $recoil, $motion->z * $recoil));

        if($player->getGameMode()->hasInstantBuild() || !$weapon->equals($inventory->getItem($slot))){
            return;
        }

        $wear = ToolInfo::getAttackWear($weapon->getId());
        $worn = $weapon;

        for($hit = 0; $hit < $hits && !$worn->isNull(); ++$hit){
            $worn = $player->wearItem($worn, $wear);
        }

        if($worn !== $weapon){
            $inventory->setItem($slot, $worn);
        }
    }

    /**
     * @throws JsonException
     */
    public function useInAir(bool $simulationTick = false) : void{
        $player = $this->player;
        $inventory = $player->getInventory();
        $held = $inventory->getItemInHand();
        $id = $held->getId();

        if($player->isDead() || $held->isNull() || $player->getGameMode() === GameMode::SPECTATOR){
            return;
        }

        $ticks = $this->getUseTicks($held);

        // The next use-in-air packet confirms the active food or drink use.
        if($this->consuming?->equals($held, false) && $this->using[0] === $inventory->getHeldSlot()){
            if($this->getTick() - $this->using[2] >= $this->using[3] - self::TICK_TOLERANCE){
                $this->release(self::CONSUME);
            }

            return;
        }

        $armorSlot = ArmorInventory::getSlotFor($id);

        if($simulationTick && ($armorSlot !== null || $ticks !== null || $id === ItemIds::CROSSBOW || $id === ItemIds::CARROT_ON_A_STICK || $id === ItemIds::EMPTY_MAP || $id === ItemIds::FIREWORK_ROCKET)){
            return;
        }

        $event = new PlayerItemUseEvent($player, $held);
        $event->call();

        if($event->isCancelled()){
            $player->getNetworkSession()->resendHeldItem();
            return;
        }

        $content = $player->getNetworkSession()->getServer()->getCustomContent();
        $onUse = $content->getItemUseHandler($id);

        if($onUse !== null){
            if(!$simulationTick){
                $cooldownTicks = $content->getItemCooldownTicks($id);

                if($cooldownTicks > 0){
                    if($this->isCoolingDown($id, 0)){
                        $player->getNetworkSession()->resendHeldItem();
                        return;
                    }

                    $this->startCooldown($id, $cooldownTicks);
                }

                $onUse($event);
            }

            return;
        }

        if($armorSlot !== null){
            $this->equipArmor($held, $armorSlot);
            return;
        }

        if($id === ItemIds::EMPTY_MAP){
            $player->getNetworkSession()->getServer()->getMapManager()->activate($player, $held);
            return;
        }

        if($id === ItemIds::SPLASH_POTION || $id === ItemIds::LINGERING_POTION){
            $this->throwPotion($held);
            return;
        }

        if($id === ItemIds::SNOWBALL || Egg::getVariant($id) !== null || $id === ItemIds::ENDER_PEARL || $id === ItemIds::EXPERIENCE_BOTTLE || $id === ItemIds::WIND_CHARGE){
            $this->throwItem($held);
            return;
        }

        if($id === ItemIds::FIREWORK_ROCKET){
            $this->useFirework($held);
            return;
        }

        if($id === ItemIds::FISHING_ROD){
            $this->useFishingRod($held);
            return;
        }

        if($id === ItemIds::CARROT_ON_A_STICK){
            $mount = $player->getVehicle();

            if($mount instanceof Pig){
                $mount->boost($player);
            }

            return;
        }

        if($id === ItemIds::GOAT_HORN){
            $this->blowHorn($held);
            return;
        }

        if($id === ItemIds::SPYGLASS){
            $slot = $player->getInventory()->getHeldSlot();

            if(($this->using[1] ?? null) !== $id || $this->using[0] !== $slot){
                $this->using = [$slot, $id, $this->getTick(), self::SPYGLASS_TICKS];
                $player->onUsingItemChanged();
            }

            return;
        }

        if($id === ItemIds::TRIDENT){
            if($held->getDamage() < $held->getMaxDurability() &&
                ($held->getEnchantmentLevel(Enchantment::RIPTIDE) === 0 || $this->canRiptide()) &&
                ($this->chargedTrident === null || !$this->chargedTrident->equals($held) || $this->using === null || $this->using[0] !== $player->getInventory()->getHeldSlot())){
                $this->using = [$player->getInventory()->getHeldSlot(), $id, $this->getTick(), self::TRIDENT_CHARGE_TICKS];
                $this->chargedTrident = clone $held;
                $player->onUsingItemChanged();
            }

            return;
        }

        if($id === ItemIds::BOW){
            if($player->getGameMode()->hasInstantBuild() || $this->findArrow() !== null){
                $this->using = [$player->getInventory()->getHeldSlot(), $id, $this->getTick(), self::BOW_TICKS];
                $player->onUsingItemChanged();
            }

            return;
        }

        if($id === ItemIds::CROSSBOW){
            $this->useCrossbow($held);
            return;
        }

        if($ticks !== null){
            $this->using = [$inventory->getHeldSlot(), $id, $this->getTick(), $ticks];
            $this->consuming = clone $held;
            $player->onUsingItemChanged();
        }elseif(!$simulationTick && Food::get($id) !== null){
            $player->getNetworkSession()->resendHeldItem();
            $player->getNetworkSession()->sendAttributes();
        }
    }

    /**
     * @internal
     * True if the custom item handled the click, false during cooldown, null to continue.
     */
    public function useOnBlock(PlayerInteractEvent $event) : ?bool{
        $id = $event->getItem()->getId();
        $content = $this->player->getNetworkSession()->getServer()->getCustomContent();
        $onUseOn = $content->getItemUseOnHandler($id);

        if($onUseOn === null){
            return null;
        }

        $cooldownTicks = $content->getItemCooldownTicks($id);

        if($cooldownTicks > 0 && $this->isCoolingDown($id, 0)){
            return false;
        }

        if(!$onUseOn($event)){
            return null;
        }

        if($cooldownTicks > 0){
            $this->startCooldown($id, $cooldownTicks);
        }

        return true;
    }

    /**
     * The client let go of the item, or finished eating it.
     * @throws JsonException
     */
    public function release(int $action) : void{
        $using = $this->using;
        $consuming = $this->consuming;
        $chargedTrident = $this->chargedTrident;
        $chargingCrossbow = $this->chargingCrossbow;
        $this->cancelUse();
        $player = $this->player;

        if($using !== null && $using[1] === ItemIds::CROSSBOW){
            if($this->getTick() - $using[2] >= $using[3] && $this->isHoldingCrossbow($using[0], $chargingCrossbow)){
                Crossbow::load($player, $player->getInventory()->getItemInHand());
            }

            return;
        }

        if($action === self::RELEASE && $using !== null && $using[1] === ItemIds::BOW && $player->getInventory()->getHeldSlot() === $using[0]){
            $this->shootBow($this->getTick() - $using[2]);
            return;
        }

        if($action === self::RELEASE && $using !== null && $using[1] === ItemIds::TRIDENT){
            $held = $player->getInventory()->getItemInHand();

            if(!$player->isDead() && $player->getGameMode()->allowsInteraction() && $player->getInventory()->getHeldSlot() === $using[0] &&
                $chargedTrident?->equals($held) && $this->getTick() - $using[2] >= self::TRIDENT_CHARGE_TICKS){
                $riptide = $held->getEnchantmentLevel(Enchantment::RIPTIDE);

                if($riptide === 0){
                    $this->throwTrident($held);
                }elseif($this->canRiptide()){
                    $this->launchRiptide($riptide);
                }else{
                    $player->getNetworkSession()->resendHeldItem();
                }
            }else{
                $player->getNetworkSession()->resendHeldItem();
            }

            return;
        }

        if($action !== self::CONSUME || $using === null || $consuming === null){
            return;
        }

        $inventory = $player->getInventory();
        $held = $inventory->getItemInHand();
        $slot = $using[0];

        if(!$player->isDead() && $player->getGameMode()->allowsInteraction() && $inventory->getHeldSlot() === $slot &&
            $consuming->equals($held, false) && $this->getUseTicks($held) !== null){
            $event = new PlayerItemConsumeEvent($player, $held);
            $event->call();

            if(!$event->isCancelled() && $inventory->getHeldSlot() === $slot && $held->equals($inventory->getItem($slot))){
                $this->consume($held);

                $session = $player->getNetworkSession();
                $id = $held->getId();
                $networkId = $session->getServer()->getItemTypeDictionary()->getRuntimeId($id);

                if($networkId !== null && $networkId >= -32768 && $networkId <= 32767){
                    $method = match($id){
                        ItemIds::POTION, ItemIds::MILK_BUCKET, ItemIds::OMINOUS_BOTTLE, ItemIds::HONEY_BOTTLE => CompletedUsingItemPacket::CONSUME,
                        default => CompletedUsingItemPacket::EAT
                    };
                    $session->sendDataPacket(CompletedUsingItemPacket::create($networkId, $method));
                }
                return;
            }
        }

        $player->getNetworkSession()->resendHeldItem();
        $player->getNetworkSession()->sendAttributes();
    }

    private function equipArmor(Item $held, int $slot) : void{
        $player = $this->player;
        $inventory = $player->getInventory();
        $armor = $player->getArmorInventory();
        $worn = $armor->getItem($slot);

        if(!$inventory->getItemInHand()->equals($held) || (!$player->getGameMode()->hasInstantBuild() && $worn->getEnchantmentLevel(Enchantment::BINDING) > 0)){
            $player->getNetworkSession()->resendHeldItem();
            $player->getNetworkSession()->getInventoryManager()?->sendSlot($armor, $slot);
            return;
        }

        $this->cancelUse();
        $remainder = clone $held;
        $armor->setItem($slot, $remainder->pop());
        $inventory->setItemInHand($worn->isNull() ? $remainder : $worn);

        if(!$worn->isNull() && !$remainder->isNull()){
            foreach($inventory->addItem($remainder) as $left){
                $player->dropItem($left);
            }
        }

        $this->playSound($held->getId() === ItemIds::ELYTRA ? LevelSoundEvent::ARMOR_EQUIP_ELYTRA : LevelSoundEvent::ARMOR_EQUIP_GENERIC);
    }

    /**
     * How long it takes to eat or drink $item, null when it cannot be right now.
     *
     * @throws JsonException
     */
    private function getUseTicks(Item $item) : ?int{
        $id = $item->getId();

        if($id === ItemIds::POTION || $id === ItemIds::MILK_BUCKET || $id === ItemIds::OMINOUS_BOTTLE){
            return self::DRINK_TICKS;
        }

        $food = Food::get($id);

        if($food === null || (!$food->isAlwaysEdible() && $this->player->getFood() >= Player::MAX_FOOD)){
            return null;
        }

        return $food->getUseTicks();
    }

    /**
     * @throws JsonException
     */
    private function consume(Item $held) : void{
        $player = $this->player;
        $effects = $player->getEffects();
        $id = $held->getId();
        $food = Food::get($id);
        $leftover = match($id){
            ItemIds::POTION => ItemIds::GLASS_BOTTLE,
            ItemIds::MILK_BUCKET => ItemIds::BUCKET,
            default => $food?->getConvertsTo()
        };

        if(!$player->getGameMode()->hasInstantBuild()){
            $inventory = $player->getInventory();

            if($held->getCount() > 1){
                $inventory->setItemInHand((clone $held)->setCount($held->getCount() - 1));

                if($leftover !== null){
                    foreach($inventory->addItem(new Item($leftover)) as $left){
                        $player->dropItem($left);
                    }
                }
            }else{
                $inventory->setItemInHand($leftover === null ? Item::air() : new Item($leftover));
            }
        }

        if($id === ItemIds::POTION){
            foreach(Potion::getEffects($held->getMeta()) as $effect){
                $effects->add($effect);
            }
        }elseif($id === ItemIds::MILK_BUCKET){
            $effects->clear();
        }elseif($id === ItemIds::OMINOUS_BOTTLE){
            $effects->add(new EffectInstance(Effect::BAD_OMEN, self::BAD_OMEN_TICKS, min($held->getMeta(), 4)));
            $this->playSound(LevelSoundEvent::APPLY_EFFECT_BAD_OMEN);
        }elseif($food !== null){
            $player->setFood(min($player->getFood() + $food->getNutrition(), Player::MAX_FOOD));
            $player->setSaturation(min($player->getSaturation() + $food->getSaturation(), (float) $player->getFood()));

            foreach($food->getEffects() as [$effect, $chance]){
                if($chance >= 1.0 || mt_rand() / mt_getrandmax() < $chance){
                    $effects->add(clone $effect);
                }
            }

            foreach($food->getRemovedEffects() as $effect){
                $effects->remove($effect);
            }

            if($food->getUseAction() === Food::ACTION_SUSPICIOUS_STEW && isset(self::STEW_EFFECTS[$held->getMeta()])){
                [$effect, $ticks] = self::STEW_EFFECTS[$held->getMeta()];
                $effects->add(new EffectInstance($effect, $ticks));
            }elseif($food->getUseAction() === Food::ACTION_CHORUS_TELEPORT){
                $this->chorusTeleport();
            }

            $this->playSound(LevelSoundEvent::BURP);

            if($id === ItemIds::ENCHANTED_GOLDEN_APPLE){
                $player->awardAchievement(Achievements::OVERPOWERED);
            }
        }
    }

    private function throwPotion(Item $held) : void{
        $player = $this->player;
        $yaw = deg2rad($player->getYaw());
        $pitch = deg2rad($player->getPitch() - 20);
        $motion = new Vector3(-sin($yaw) * cos($pitch) * self::THROW_SPEED, -sin($pitch) * self::THROW_SPEED, cos($yaw) * cos($pitch) * self::THROW_SPEED);
        $eyes = $player->getEyePosition();

        $potion = new ThrownPotion($player->getWorld(), new Vector3($eyes->x, $eyes->y - 0.1, $eyes->z), $held, $motion, $player, spawn: false);

        if(!$this->launchThrownItem($potion)){
            return;
        }

        $packet = LevelSoundEventPacket::create(LevelSoundEvent::THROW, $eyes->x, $eyes->y, $eyes->z);
        $packet->entityType = "minecraft:player";
        $player->getWorld()->broadcastPacket($eyes->getFloorX(), $eyes->getFloorZ(), $packet);

        if(!$player->getGameMode()->hasInstantBuild()){
            $player->getInventory()->setItemInHand($held->getCount() > 1 ? (clone $held)->setCount($held->getCount() - 1) : Item::air());
        }
    }

    /**
     * Snowballs, eggs and ender pearls fly straight where the player looks. Pearls wait a
     * second between throws.
     */
    private function throwItem(Item $held) : void{
        $player = $this->player;
        $id = $held->getId();

        if(($id === ItemIds::ENDER_PEARL && $this->isCoolingDown(self::PEARL_COOLDOWN)) ||
            ($id === ItemIds::WIND_CHARGE && $this->isCoolingDown(self::WIND_CHARGE_COOLDOWN, 0))){
            $player->getNetworkSession()->resendHeldItem();
            return;
        }

        $eyes = $player->getEyePosition();
        $position = match($id){
            ItemIds::SNOWBALL => $eyes->add(0.0, -Snowball::PLAYER_LAUNCH_OFFSET, 0.0),
            ItemIds::ENDER_PEARL, ItemIds::EXPERIENCE_BOTTLE, ItemIds::WIND_CHARGE => $eyes->add(0.0, -0.1, 0.0),
            default => $eyes
        };
        $yaw = $player->getYaw();
        $pitch = $player->getPitch();
        $motion = match($id){
            ItemIds::EXPERIENCE_BOTTLE => Projectile::aimFromRotation($yaw, $pitch + ExperienceBottle::ANGLE_OFFSET, ExperienceBottle::VELOCITY, 0.0),
            ItemIds::ENDER_PEARL => Projectile::aimFromRotation($yaw, $pitch, EnderPearl::VELOCITY, 1.0),
            ItemIds::WIND_CHARGE => Projectile::aimFromRotation($yaw, $pitch, WindCharge::PLAYER_VELOCITY, 1.0),
            default => Projectile::aimFromRotation($yaw, $pitch, Throwable::VELOCITY, 0.0)
        };

        $projectile = match($id){
            ItemIds::SNOWBALL => new Snowball($player->getWorld(), $position, $motion, $player, spawn: false),
            ItemIds::ENDER_PEARL => new EnderPearl($player->getWorld(), $position, $motion, $player, spawn: false),
            ItemIds::WIND_CHARGE => new WindCharge($player->getWorld(), $position, $motion, $player, spawn: false),
            ItemIds::EXPERIENCE_BOTTLE => new ExperienceBottle($player->getWorld(), $position, $motion, $player, spawn: false),
            default => new Egg($player->getWorld(), $position, $motion, $player, Egg::getVariant($id) ?? ClimateVariant::TEMPERATE, spawn: false)
        };

        if(!$this->launchThrownItem($projectile)){
            return;
        }

        if($id === ItemIds::ENDER_PEARL){
            $this->startCooldown(self::PEARL_COOLDOWN, self::PEARL_COOLDOWN_TICKS);
        }elseif($id === ItemIds::WIND_CHARGE){
            $this->startCooldown(self::WIND_CHARGE_COOLDOWN, self::WIND_CHARGE_COOLDOWN_TICKS);
            $player->swingArm(AnimatePacket::SWING_INTERACT);
        }

        if($projectile instanceof Throwable){
            $forward = Projectile::aimFromRotation($yaw, 0.0, 0.15, 0.0);
            $sound = $position->add($forward->x, -0.2, $forward->z);
            $packet = LevelSoundEventPacket::create(LevelSoundEvent::THROW, $sound->x, $sound->y, $sound->z);
            $packet->entityType = $projectile->getNetworkTypeId();
            $packet->entityUniqueId = $projectile->getId();
        }else{
            $packet = LevelSoundEventPacket::create(LevelSoundEvent::THROW, $eyes->x, $eyes->y, $eyes->z);
            $packet->entityType = "minecraft:player";
        }

        $player->getWorld()->broadcastPacket($eyes->getFloorX(), $eyes->getFloorZ(), $packet);

        if(!$player->getGameMode()->hasInstantBuild()){
            $player->getInventory()->setItemInHand($held->getCount() > 1 ? (clone $held)->setCount($held->getCount() - 1) : Item::air());
        }
    }

    /**
     * @internal
     */
    public function useFirework(Item $held, ?UseItemData $block = null) : bool{
        $player = $this->player;
        $inventory = $player->getInventory();
        $world = $player->getWorld();
        $attached = $block === null;

        if($player->isDead() || !$player->getGameMode()->allowsInteraction() || $held->getId() !== ItemIds::FIREWORK_ROCKET ||
            !$held->equals($inventory->getItemInHand()) || ($attached && !$player->isGliding())){
            return false;
        }

        if($block === null){
            $rocket = new FireworkRocket($world, $player->getPosition(), $player, $held, $player->getYaw(), $player->getPitch(), spawn: false, attached: true);
        }else{
            if($block->face < Facing::DOWN || $block->face > Facing::EAST ||
                !is_finite($block->clickX) || !is_finite($block->clickY) || !is_finite($block->clickZ)){
                return false;
            }

            [$dx, $dy, $dz] = Facing::offset($block->face);
            $edge = 0.5 + FireworkRocket::SIZE / 2;
            $position = new Vector3(
                $block->x + ($dx === 0 ? max(0.0, min(1.0, $block->clickX)) : 0.5 + $dx * $edge),
                $block->y + max(0.0, min(1.0, $block->clickY)) + min(0, $dy) * FireworkRocket::SIZE,
                $block->z + ($dz === 0 ? max(0.0, min(1.0, $block->clickZ)) : 0.5 + $dz * $edge)
            );

            if($position->y < $world->getMinY() || $position->y >= $world->getMaxY() + 1 || !$world->isChunkLoaded($position->getChunkX(), $position->getChunkZ())){
                return false;
            }

            $rocket = new FireworkRocket($world, $position, $player, $held, 0.0, -90.0, spawn: false, crossbow: false);
        }

        if(!$this->launchThrownItem($rocket, requiresGliding: $attached)){
            return false;
        }

        if(!$player->getGameMode()->hasInstantBuild()){
            $inventory->setItemInHand($held->getCount() > 1 ? (clone $held)->setCount($held->getCount() - 1) : Item::air());
        }

        if($attached){
            $player->sendMovementEffect(MovementEffectType::GLIDE_BOOST, $rocket->getLifetime());
            $this->playSound(LevelSoundEvent::LAUNCH);
        }

        return true;
    }

    private function useFishingRod(Item $held) : void{
        $player = $this->player;
        $hook = $player->fishingHook;

        if($hook !== null){
            $wear = $hook->reel();
            $player->fishingHook = null;

            if(!$player->getGameMode()->hasInstantBuild()){
                $player->wearHeld($wear);
            }

            return;
        }

        $player->fishingHook = new FishingHook($player->getWorld(), $player, $held->getEnchantmentLevel(Enchantment::LURE), $held->getEnchantmentLevel(Enchantment::LUCK_OF_THE_SEA));

        $eyes = $player->getEyePosition();
        $packet = LevelSoundEventPacket::create(LevelSoundEvent::THROW, $eyes->x, $eyes->y, $eyes->z);
        $packet->entityType = "minecraft:player";
        $player->getWorld()->broadcastPacket($eyes->getFloorX(), $eyes->getFloorZ(), $packet);
    }

    /**
     * How strong a bow drawn for $ticks shoots, 0 to 1, full after a second.
     */
    public static function getBowPower(int $ticks) : float{
        $charge = $ticks / 20;
        return min(1.0, ($charge * $charge + $charge * 2) / 3);
    }

    /**
     * @return array{Inventory, int}|null
     */
    private function findArrow() : ?array{
        $offHand = $this->player->getOffHandInventory();

        if($offHand->getItem(0)->getId() === ItemIds::ARROW){
            return [$offHand, 0];
        }

        $inventory = $this->player->getInventory();

        for($slot = 0; $slot < $inventory->getSize(); ++$slot){
            if($inventory->getItem($slot)->getId() === ItemIds::ARROW){
                return [$inventory, $slot];
            }
        }

        return null;
    }

    private function shootBow(int $ticks) : void{
        $player = $this->player;
        $inventory = $player->getInventory();
        $slot = $inventory->getHeldSlot();
        $bow = $inventory->getItemInHand();
        $power = self::getBowPower($ticks);
        $found = $this->findArrow();
        $mode = $player->getGameMode();
        $creative = $mode->hasInstantBuild();

        if($player->isDead() || !$mode->allowsInteraction() || $bow->getId() !== ItemIds::BOW || $power < 0.1 || ($found === null && !$creative)){
            return;
        }

        $arrow = $found !== null ? $found[0]->getItem($found[1]) : new Item(ItemIds::ARROW);
        $tipped = $arrow->getMeta() > 0;
        $infinite = $creative || ($bow->getEnchantmentLevel(Enchantment::INFINITY) > 0 && !$tipped);

        $eyes = $player->getEyePosition();
        $motion = Projectile::aimFromRotation($player->getYaw(), $player->getPitch(), $power * 3.0, 1.0);
        $shot = new Arrow($player->getWorld(), new Vector3($eyes->x, $eyes->y - 0.1, $eyes->z), $motion, $player, $infinite ? Arrow::PICKUP_CREATIVE : Arrow::PICKUP_ANY, spawn: false);

        $shot->setCritical($power >= 1.0);

        if($tipped){
            $shot->setPotion($arrow->getMeta() - 1, allowWater: true);
        }

        $powerLevel = $bow->getEnchantmentLevel(Enchantment::POWER);

        if($powerLevel > 0){
            $shot->setBaseDamage($shot->getBaseDamage() + $powerLevel * 0.5 + 0.5);
        }

        $shot->setPunch($bow->getEnchantmentLevel(Enchantment::PUNCH));
        $shot->setBurning($bow->getEnchantmentLevel(Enchantment::FLAME) > 0);

        if(!EntityShootBowEvent::canShoot($player, $bow, $shot, $power) || $player->getGameMode() !== $mode ||
            $slot !== $inventory->getHeldSlot() || !$bow->equals($inventory->getItemInHand()) ||
            ($found !== null && !$arrow->equals($found[0]->getItem($found[1]))) || !$shot->spawn()){
            $shot->close();
            $session = $player->getNetworkSession();
            $session->resendHeldItem();

            if($found !== null && !$infinite){
                $session->getInventoryManager()?->sendSlot($found[0], $found[1]);
            }

            return;
        }

        $packet = LevelSoundEventPacket::create(LevelSoundEvent::BOW, $eyes->x, $eyes->y, $eyes->z);
        $packet->entityType = "minecraft:player";
        $player->getWorld()->broadcastPacket($eyes->getFloorX(), $eyes->getFloorZ(), $packet);

        if($creative){
            return;
        }

        if(!$infinite && $found !== null){
            [$inventory, $slot] = $found;
            $inventory->setItem($slot, $arrow->getCount() > 1 ? (clone $arrow)->setCount($arrow->getCount() - 1) : Item::air());
        }

        $player->wearHeld(1);
    }

    private function useCrossbow(Item $held) : void{
        $player = $this->player;
        $ammo = Crossbow::getChargedItem($held);

        if($ammo !== null){
            $this->cancelUse();
            Crossbow::shoot($player, $held, $ammo);
            return;
        }

        if($this->isHoldingCrossbow($this->using[0] ?? -1, $this->chargingCrossbow) ||
            (!$player->getGameMode()->hasInstantBuild() && Crossbow::findAmmo($player) === null)){
            return;
        }

        $this->chargingCrossbow = clone $held;
        $this->using = [$player->getInventory()->getHeldSlot(), ItemIds::CROSSBOW, $this->getTick(), Crossbow::getChargeTicks($held)];
        $player->onUsingItemChanged();
        Crossbow::playSound($player, $held->getEnchantmentLevel(Enchantment::QUICK_CHARGE) > 0 ? LevelSoundEvent::CROSSBOW_QUICK_CHARGE_START : LevelSoundEvent::CROSSBOW_LOADING_START);
    }

    private function isHoldingCrossbow(int $slot, ?Item $crossbow) : bool{
        $player = $this->player;
        $inventory = $player->getInventory();

        return !$player->isDead() && $player->getGameMode()->allowsInteraction() && $slot === $inventory->getHeldSlot() &&
            $crossbow?->equals($inventory->getItemInHand()) === true;
    }

    private function canRiptide() : bool{
        $position = $this->player->getPosition();

        return $this->player->isInWater() ||
            $this->player->getWorld()->isRainingAt($position->getFloorX(), $position->getFloorY(), $position->getFloorZ());
    }

    private function launchRiptide(int $level) : void{
        $level = min(3, $level);
        $player = $this->player;
        $direction = Projectile::aimFromRotation($player->getYaw(), $player->getPitch(), 0.75 * ($level + 1), 0.0);
        $player->setMotion($direction);
        $this->riptideTicks = self::RIPTIDE_TICKS;
        $this->riptideMotion = $direction;
        $player->onUsingItemChanged();
        $this->playSound(match($level){
            1 => LevelSoundEvent::ITEM_TRIDENT_RIPTIDE_1,
            2 => LevelSoundEvent::ITEM_TRIDENT_RIPTIDE_2,
            default => LevelSoundEvent::ITEM_TRIDENT_RIPTIDE_3
        });
    }

    private function throwTrident(Item $held) : void{
        $player = $this->player;
        $creative = $player->getGameMode()->hasInstantBuild();
        $trident = $creative ? clone $held : $player->wearItem($held, 1);
        $eyes = $player->getEyePosition()->add(0.0, -0.1, 0.0);
        $motion = Projectile::aimFromRotation($player->getYaw(), $player->getPitch(), 4.0, 1.0);

        $projectile = new ThrownTrident($player->getWorld(), $eyes, $motion, $player, $trident, $creative, spawn: false);

        if(!$this->launchThrownItem($projectile)){
            return;
        }

        if(!$creative){
            $player->getInventory()->setItemInHand(Item::air());
        }

        $this->playSound(LevelSoundEvent::ITEM_TRIDENT_THROW);
    }

    private function launchThrownItem(Projectile|ThrownPotion|FireworkRocket $projectile, bool $requiresGliding = false) : bool{
        $player = $this->player;
        $inventory = $player->getInventory();
        $slot = $inventory->getHeldSlot();
        $held = $inventory->getItemInHand();
        $mode = $player->getGameMode();

        if(ProjectileLaunchEvent::canLaunch($projectile) && $player->getGameMode() === $mode &&
            (!$requiresGliding || $player->isGliding()) &&
            $slot === $inventory->getHeldSlot() && $held->equals($inventory->getItemInHand()) && $projectile->spawn()){
            return true;
        }

        $projectile->close();
        $player->getNetworkSession()->resendHeldItem();
        return false;
    }

    /**
     * Chorus fruit sends the player somewhere close they can stand.
     */
    private function chorusTeleport() : void{
        $player = $this->player;
        $world = $player->getWorld();
        $position = $player->getPosition();

        for($try = 0; $try < self::CHORUS_TRIES; ++$try){
            $x = (int) floor($position->x) + mt_rand(-self::CHORUS_RANGE, self::CHORUS_RANGE);
            $z = (int) floor($position->z) + mt_rand(-self::CHORUS_RANGE, self::CHORUS_RANGE);

            if(!$world->isChunkLoaded($x >> 4, $z >> 4)){
                continue;
            }

            for($y = min((int) floor($position->y) + self::CHORUS_RANGE, Chunk::MAX_Y - 1); $y > (int) floor($position->y) - self::CHORUS_RANGE && $y > Chunk::MIN_Y; --$y){
                if(BlockCollision::isSolid($world->getBlock($x, $y - 1, $z)) && !BlockCollision::isSolid($world->getBlock($x, $y, $z)) && !BlockCollision::isSolid($world->getBlock($x, $y + 1, $z))){
                    $this->playSound(LevelSoundEvent::TELEPORT);
                    $player->teleport(new Vector3($x + 0.5, (float) $y, $z + 0.5));
                    $this->playSound(LevelSoundEvent::TELEPORT);
                    return;
                }
            }
        }
    }

    private function blowHorn(Item $held) : void{
        $sound = self::HORN_SOUNDS[$held->getMeta()] ?? null;

        if($sound === null || $this->isCoolingDown(ItemIds::GOAT_HORN, 0)){
            return;
        }

        $player = $this->player;
        $this->using = [$player->getInventory()->getHeldSlot(), ItemIds::GOAT_HORN, $this->getTick(), self::HORN_USE_TICKS];
        $this->startCooldown(ItemIds::GOAT_HORN, self::HORN_COOLDOWN_TICKS);
        $player->onUsingItemChanged();

        $eyes = $player->getEyePosition();
        $packet = LevelSoundEventPacket::create($sound, $eyes->x, $eyes->y, $eyes->z);
        $packet->entityType = EntityIds::PLAYER;
        $packet->entityUniqueId = $player->getId();
        $player->getWorld()->broadcastPacket($eyes->getFloorX(), $eyes->getFloorZ(), $packet);
    }

    /**
     * Whether items of $category cannot be used yet, allowing for client clock drift.
     */
    private function isCoolingDown(string $category, int $tolerance = self::TICK_TOLERANCE) : bool{
        return ($this->cooldowns[$category] ?? 0) - $tolerance > $this->getTick();
    }

    private function startCooldown(string $category, int $ticks) : void{
        $this->cooldowns[$category] = $this->getTick() + $ticks;
        $this->player->getNetworkSession()->sendDataPacket(PlayerStartItemCooldownPacket::create($category, $ticks));
    }

    private function playSound(string $sound) : void{
        $position = $this->player->getPosition();
        $this->player->getWorld()->broadcastPacket($position->getFloorX(), $position->getFloorZ(), LevelSoundEventPacket::create($sound, $position->x, $position->y, $position->z));
    }

    private function getTick() : int{
        return $this->player->getNetworkSession()->getServer()->getCurrentTick();
    }
}