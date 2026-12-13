<?php

declare(strict_types=1);

namespace raspberry\player;

use raspberry\block\ItemBlocks;
use raspberry\block\entity\Banner;
use raspberry\block\entity\Bed;
use raspberry\block\entity\DecoratedPot;
use raspberry\block\entity\ShulkerBox;

use raspberry\entity\EntityFactory;
use raspberry\entity\Mob;

use raspberry\event\player\PlayerItemHeldEvent;

use raspberry\inventory\PlayerInventory;

use raspberry\item\Item;

use raspberry\math\Vector3;

use raspberry\network\mcpe\protocol\GuiDataPickItemPacket;
use raspberry\network\mcpe\protocol\PlayerHotbarPacket;

class ItemPicker{

    private Player $player;

    public function __construct(Player $player){
        $this->player = $player;
    }

    public function pickBlock(int $x, int $y, int $z, bool $withData = false) : bool{
        $player = $this->player;
        $world = $player->getWorld();
        $session = $player->getNetworkSession();
        $creative = $player->getGameMode() === GameMode::CREATIVE;
        $reach = $creative ? BlockBreaker::CREATIVE_REACH : BlockBreaker::REACH;

        if($player->isDead() || !$player->getGameMode()->allowsInteraction() ||
            $y < $world->getMinY() || $y > $world->getMaxY() || !$session->hasChunk($x >> 4, $z >> 4) ||
            !$world->isChunkLoaded($x >> 4, $z >> 4) || $player->getEyePosition()->distance(new Vector3($x + 0.5, $y + 0.5, $z + 0.5)) > $reach){
            return false;
        }

        $type = $world->getBlock($x, $y, $z)->getName();
        $id = ItemBlocks::getItemIdForBlock($type);

        if($id === null || $session->getServer()->getItemTypeDictionary()->getRuntimeId($id) === null){
            return false;
        }

        $item = new Item($id);
        $entity = $world->getBlockEntity($x, $y, $z);
        $copyData = $creative && $withData;

        if($entity instanceof Bed || $entity instanceof Banner || ($copyData && ($entity instanceof DecoratedPot || $entity instanceof ShulkerBox))){
            $item = $entity->getDrops([$item])[0] ?? $item;

            if($entity instanceof Banner && !$copyData){
                $item = new Item($item->getId(), 1, $item->getMeta());
            }
        }

        return $this->pick($item, $creative);
    }

    public function pickActor(int $actorId) : bool{
        $player = $this->player;

        if($player->isDead() || $player->getGameMode() !== GameMode::CREATIVE){
            return false;
        }

        $target = $player->getWorld()->getEntity($actorId);

        if(!$target instanceof Mob || $target->isClosed() || !$target->isAlive() || !isset($target->getViewers()[$player->getId()]) ||
            $target->distanceToBox($player->getEyePosition()) > BlockBreaker::CREATIVE_REACH){
            return false;
        }

        $egg = $target->getNetworkTypeId() . "_spawn_egg";
        $dictionary = $player->getNetworkSession()->getServer()->getItemTypeDictionary();

        return $dictionary->getRuntimeId($egg) !== null && EntityFactory::getSpawnEggType($egg) !== null && $this->pick(new Item($egg), true);
    }

    private function pick(Item $item, bool $create) : bool{
        $inventory = $this->player->getInventory();
        $held = $inventory->getHeldSlot();
        $heldItem = $inventory->getItem($held);

        if($heldItem->canStackWith($item)){
            return $this->showPick($heldItem, $held);
        }

        foreach($inventory->getContents() as $slot => $existing){
            if(!$existing->canStackWith($item)){
                continue;
            }

            if($slot < PlayerInventory::HOTBAR_SIZE){
                return $this->select($slot, $existing);
            }

            $inventory->setItem($slot, $heldItem);
            $inventory->setItem($held, $existing);
            return $this->showPick($existing, $held);
        }

        if(!$create){
            return false;
        }

        $empty = $inventory->firstEmpty();

        if($empty >= 0 && $empty < PlayerInventory::HOTBAR_SIZE){
            return $this->select($empty, $item, true);
        }

        if($empty >= PlayerInventory::HOTBAR_SIZE){
            $inventory->setItem($empty, $heldItem);
        }

        $inventory->setItem($held, $item);
        return $this->showPick($item, $held);
    }

    private function select(int $slot, Item $item, bool $place = false) : bool{
        $player = $this->player;
        $inventory = $player->getInventory();

        if($slot !== $inventory->getHeldSlot()){
            $event = new PlayerItemHeldEvent($player, $slot, clone $item);
            $event->call();

            if($event->isCancelled() || ($place ? !$inventory->isSlotEmpty($slot) : !$inventory->getItem($slot)->equals($item))){
                return false;
            }
        }

        if($place){
            $inventory->setItem($slot, $item);
        }

        $inventory->setHeldSlot($slot);
        $player->getNetworkSession()->sendDataPacket(PlayerHotbarPacket::create($slot));
        return $this->showPick($item, $slot);
    }

    private function showPick(Item $item, int $slot) : bool{
        $this->player->getNetworkSession()->sendDataPacket(GuiDataPickItemPacket::create($item->getDisplayName(), "", $slot));
        return true;
    }
}