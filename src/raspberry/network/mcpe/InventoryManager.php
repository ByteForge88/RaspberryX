<?php

declare(strict_types=1);

namespace raspberry\network\mcpe;

use raspberry\block\entity\BlockEntity;

use raspberry\entity\Entity;
use raspberry\entity\EntityIds;
use raspberry\entity\Living;
use raspberry\entity\Rideable;

use raspberry\inventory\Inventory;
use raspberry\inventory\InventoryListener;
use raspberry\inventory\MountInventory;
use raspberry\inventory\TradeOffer;

use raspberry\event\inventory\InventoryCloseEvent;

use raspberry\item\Item;

use raspberry\network\mcpe\protocol\ClientboundStonecutterSetRecipePacket;
use raspberry\network\mcpe\protocol\ContainerClosePacket;
use raspberry\network\mcpe\protocol\ContainerOpenPacket;
use raspberry\network\mcpe\protocol\InventoryContentPacket;
use raspberry\network\mcpe\protocol\MobEquipmentPacket;
use raspberry\network\mcpe\protocol\InventorySlotPacket;
use raspberry\network\mcpe\protocol\PlayerHotbarPacket;
use raspberry\network\mcpe\protocol\UpdateEquipPacket;
use raspberry\network\mcpe\protocol\VirtualContainerClosePacket;
use raspberry\network\mcpe\protocol\VirtualContainerOpenPacket;
use raspberry\network\mcpe\protocol\types\ItemInstance;
use raspberry\network\mcpe\protocol\types\inventory\ContainerIds;
use raspberry\network\mcpe\protocol\types\inventory\VirtualContainerCloseCause;
use raspberry\network\mcpe\protocol\types\inventory\VirtualContainerCloseKind;

use raspberry\player\Player;
use raspberry\player\ContainerOpener;
use raspberry\player\GameMode;

use Closure;
use UnexpectedValueException;

use function array_any;
use function array_fill;
use function array_unique;
use function array_values;
use function count;
use function in_array;
use function ksort;
use function spl_object_id;
use function strlen;

class InventoryManager implements InventoryListener{

    private const int MAX_WINDOW_ID = 99;
    private const int VIRTUAL_CLOSE_TIMEOUT_TICKS = 100;

    private NetworkSession $session;

    private Player $player;

    /** @var array<int, Inventory> */
    private array $inventories = [];

    /** @var array<int, int> inventory => window ID */
    private array $windows = [];

    /** @var array<int, int> */
    private array $offsets = [];

    private ?ContainerWindow $window = null;

    private bool $replacingWindow = false;

    private ?VirtualContainerWindow $closingVirtualWindow = null;

    private int $virtualCloseDeadline = 0;

    private int $lastVirtualSessionId = 0;

    private int $stonecutterRecipeIndex = -1;

    private ?Item $stonecutterSelectionInput = null;

    private int $lastWindowId = 0;

    /** @var array<int, array<int, int>> */
    private array $stackIds = [];

    private int $nextStackId = 1;

    private bool $quiet = false;

    private ?bool $pendingTradeClose = null;

    public function __construct(NetworkSession $session, Player $player){
        $this->session = $session;
        $this->player = $player;

        $this->addWindow($player->getInventory(), InventoryContentPacket::WINDOW_INVENTORY);
        $this->addWindow($player->getArmorInventory(), InventoryContentPacket::WINDOW_ARMOR);
        $this->addWindow($player->getOffHandInventory(), InventoryContentPacket::WINDOW_OFFHAND);
        $this->addWindow($player->getUIInventory(), InventoryContentPacket::WINDOW_UI);

        $player->getInventory()->addHeldSlotListener(function(int $slot) : void{
            $this->player->broadcastHeldItem();
        });
    }

    public function sendAll() : void{
        foreach(array_unique($this->windows) as $windowId){
            $this->sendWindow($windowId);
        }

        $this->session->sendDataPacket(PlayerHotbarPacket::create($this->player->getInventory()->getHeldSlot()));
    }

    public function getStackId(Inventory $inventory, int $slot) : int{
        return $this->stackIds[spl_object_id($inventory)][$slot] ?? 0;
    }

    public function syncHeldItem() : void{
        $inventory = $this->player->getInventory();
        $slot = $inventory->getHeldSlot();

        $this->session->sendDataPacket(MobEquipmentPacket::create($this->player->getId(),
            $this->toInstance($inventory, $slot, $inventory->getItemInHand()), $slot, InventoryContentPacket::WINDOW_INVENTORY));
    }

    /**
     * Sends one slot again, when the client asks for it.
     */
    public function sendSlot(Inventory $inventory, int $slot) : void{
        $key = spl_object_id($inventory);

        if(isset($this->windows[$key])){
            $this->sendSlotUpdate($this->windows[$key], $slot + $this->offsets[$key], $this->toInstance($inventory, $slot, $inventory->getItem($slot)));
        }
    }

    public function getWindow() : ?ContainerWindow{
        return $this->window;
    }

    public function getVirtualContainer() : ?Inventory{
        return $this->window instanceof VirtualContainerWindow ? $this->window->inventory : null;
    }

    public function hasVirtualContainerScreen() : bool{
        return $this->window instanceof VirtualContainerWindow || $this->closingVirtualWindow !== null;
    }

    public function openVirtualContainer(Inventory $inventory, string $title) : bool{
        if($inventory->getSize() > VirtualContainerOpenPacket::MAX_SLOTS || strlen($title) > VirtualContainerOpenPacket::MAX_TITLE_BYTES ||
            $this->window !== null || $this->closingVirtualWindow !== null || $this->replacingWindow ||
            isset($this->windows[spl_object_id($inventory)]) || !$this->session->canOpenVirtualContainer()){
            return false;
        }

        $this->lastWindowId = $this->lastWindowId % self::MAX_WINDOW_ID + 1;
        $window = new VirtualContainerWindow($this->lastWindowId, ++$this->lastVirtualSessionId, $inventory);
        $this->window = $window;
        $this->addWindow($inventory, $window->getWindowId(), 0, false);

        $slots = [];

        foreach($inventory->getContents(true) as $slot => $item){
            $slots[] = $this->toInstance($inventory, $slot, $item);
        }

        $this->session->sendDataPacket(new VirtualContainerOpenPacket($window->getWindowId(), $window->sessionId, $title, $slots));
        return true;
    }

    public function closeVirtualContainer() : bool{
        if(!$this->window instanceof VirtualContainerWindow){
            return false;
        }

        $this->closeWindow(true);
        return true;
    }

    public function handleVirtualContainerClose(VirtualContainerClosePacket $packet) : void{
        $window = $this->closingVirtualWindow ?? $this->window;

        if(!$window instanceof VirtualContainerWindow || $packet->kind !== VirtualContainerCloseKind::CLOSED ||
            $packet->sessionId !== $window->sessionId){
            return;
        }

        $cause = $this->closingVirtualWindow !== null ? VirtualContainerCloseCause::SERVER_REQUESTED : $packet->cause;
        $this->finishVirtualClose($window, $cause, true);
    }

    public function tick(int $currentTick) : void{
        if($this->window instanceof TradeWindow && ($this->pendingTradeClose !== null || !$this->canUseTrade($this->window->getActor()))){
            $this->closeWindow($this->pendingTradeClose ?? true);
        }

        if($this->window?->getType() === ContainerWindow::TYPE_HORSE){
            $mount = $this->window->getActor();

            if(!$mount instanceof Rideable || !$this->canUseMountInventory($mount)){
                $this->closeWindow(true);
            }
        }

        if($this->closingVirtualWindow !== null && $currentTick >= $this->virtualCloseDeadline){
            $this->finishVirtualClose($this->closingVirtualWindow, VirtualContainerCloseCause::SERVER_REQUESTED, false);
        }
    }

    public function canUseMountInventory(Entity&Rideable $mount) : bool{
        return $this->session->getState() === NetworkSession::STATE_IN_GAME && $this->player->isAlive() &&
            $this->player->getGameMode() !== GameMode::SPECTATOR && !$mount->isClosed() &&
            (!$mount instanceof Living || $mount->isAlive()) && $mount->getWorld() === $this->player->getWorld() &&
            isset($mount->getViewers()[$this->player->getId()]) &&
            $this->player->getEyePosition()->distanceSquared($mount->getPosition()) <= ContainerOpener::MAX_DISTANCE ** 2;
    }

    public function openMountInventory(Entity&Rideable $mount, MountInventory $inventory) : bool{
        if($this->window !== null || $this->closingVirtualWindow !== null || $this->replacingWindow ||
            isset($this->windows[spl_object_id($inventory)]) || !$this->session->canOpenVirtualContainer() || !$this->canUseMountInventory($mount)){
            return false;
        }

        $position = $mount->getPosition();
        $windowId = $this->lastWindowId % self::MAX_WINDOW_ID + 1;
        $this->session->sendDataPacket(new UpdateEquipPacket($windowId, ContainerWindow::TYPE_HORSE, 0, $mount->getId(), $inventory->getSlotData()));
        $this->openWindow(ContainerWindow::TYPE_HORSE, [[$position->getFloorX(), $position->getFloorY(), $position->getFloorZ()]],
            [ContainerIds::HORSE_EQUIP], [$inventory], actor: $mount);
        return true;
    }

    public function canUseTrade(?Entity $merchant) : bool{
        return $merchant !== null && $this->session->getState() === NetworkSession::STATE_IN_GAME &&
            $this->player->isAlive() && $this->player->getGameMode()->allowsInteraction() && !$merchant->isClosed() &&
            (!$merchant instanceof Living || $merchant->isAlive()) && $merchant->getWorld() === $this->player->getWorld() &&
            isset($merchant->getViewers()[$this->player->getId()]) &&
            $merchant->distanceToBox($this->player->getEyePosition()) <= ContainerOpener::MAX_DISTANCE;
    }

    /**
     * @param list<TradeOffer> $offers
     */
    public function openTrade(Entity $merchant, array $offers, string $title) : bool{
        if($this->quiet || $this->window !== null || $this->closingVirtualWindow !== null || $this->replacingWindow ||
            !$this->session->canOpenVirtualContainer() || !$this->canUseTrade($merchant) ||
            !in_array($merchant->getNetworkTypeId(), [EntityIds::VILLAGER, EntityIds::VILLAGER_V2, EntityIds::WANDERING_TRADER], true) ||
            $offers === [] || count($offers) > TradeWindow::MAX_OFFERS || strlen($title) > 256){
            return false;
        }

        $items = $this->session->getServer()->getItemTypeDictionary();
        foreach($offers as $offer){
            if(!$offer instanceof TradeOffer){
                return false;
            }

            foreach([$offer->getFirstCost(), $offer->getSecondCost(), $offer->getResult()] as $item){
                if($item !== null && $items->getRuntimeId($item->getId()) === null){
                    return false;
                }
            }
        }

        $this->lastWindowId = $this->lastWindowId % self::MAX_WINDOW_ID + 1;
        $this->window = new TradeWindow($this->lastWindowId, $merchant, $this->player, $title, $offers);
        return $this->sendTradeOffers();
    }

    public function sendTradeOffers() : bool{
        if(!$this->window instanceof TradeWindow || $this->pendingTradeClose !== null || !$this->canUseTrade($this->window->getActor())){
            return false;
        }

        $this->session->sendDataPacket($this->window->createOffersPacket());
        return true;
    }

    public function isTradeClosing() : bool{
        return $this->pendingTradeClose !== null;
    }

    public function getStonecutterRecipeIndex() : ?int{
        return $this->window?->getType() === ContainerWindow::TYPE_STONECUTTER ? $this->stonecutterRecipeIndex : null;
    }

    public function setStonecutterRecipeIndex(int $index) : bool{
        $window = $this->window;

        if($window?->getType() !== ContainerWindow::TYPE_STONECUTTER || $index < -1){
            return false;
        }

        $input = $this->player->getUIInventory()->getItem(Player::UI_STONECUTTER_INPUT);

        if($index >= 0 && $index >= $this->session->getServer()->getCraftingManager()->countStonecutterRecipes($input)){
            return false;
        }

        if($this->stonecutterRecipeIndex !== $index){
            $this->stonecutterRecipeIndex = $index;
            $this->stonecutterSelectionInput = $index === -1 ? null : $input;
            $this->session->sendDataPacket(new ClientboundStonecutterSetRecipePacket($this->player->getId(), $window->getWindowId(), $index));
        }

        return true;
    }

    /**
     * Opens a container screen showing $inventories (none for a crafting table), closing the
     * one that was open.
     *
     * @param int $type
     * @param list<array{int, int, int}> $positions the blocks it belongs to, the first is the one opened
     * @param list<int> $slotContainerIds the container IDs of its slots in inventory requests
     * @param list<Inventory> $inventories
     * @param (Closure() : void)|null $onClose
     * @param BlockEntity|null $entity
     * @param Entity|null $actor the entity whose screen it is, like a chest boat
     * @return ContainerWindow
     */
    public function openWindow(int $type, array $positions, array $slotContainerIds, array $inventories, ?Closure $onClose = null, ?BlockEntity $entity = null, ?Entity $actor = null) : ContainerWindow{
        if($this->quiet && $this->window instanceof TradeWindow){
            throw new UnexpectedValueException("A trade request is still being processed");
        }

        $this->closeWindowForReplacement();

        $this->lastWindowId = $this->lastWindowId % self::MAX_WINDOW_ID + 1;
        $window = new ContainerWindow($this->lastWindowId, $type, $positions, $slotContainerIds, $inventories, $onClose, $entity, $actor);
        $this->window = $window;

        [$x, $y, $z] = $positions[0];
        $this->session->sendDataPacket(ContainerOpenPacket::create($window->getWindowId(), $type, $x, $y, $z, $actor?->getId() ?? -1));

        foreach($window->getParts() as [$inventory, $offset]){
            $this->addWindow($inventory, $window->getWindowId(), $offset, false);
        }

        if($window->getParts() !== []){
            $this->sendWindow($window->getWindowId());
        }

        return $window;
    }

    /**
     * Opens a screen the server keeps nothing for, like a lectern's book. The client does not
     * say when it closes.
     */
    public function openScreen(int $type, int $x, int $y, int $z) : void{
        if($this->hasVirtualContainerScreen() || ($this->quiet && $this->window instanceof TradeWindow)){
            return;
        }

        $this->closeWindowForReplacement();

        $this->lastWindowId = $this->lastWindowId % self::MAX_WINDOW_ID + 1;
        $this->session->sendDataPacket(ContainerOpenPacket::create($this->lastWindowId, $type, $x, $y, $z, -1));
    }

    private function closeWindowForReplacement() : void{
        $this->replacingWindow = true;

        try{
            $this->closeWindow(true);
        }finally{
            $this->replacingWindow = false;
        }
    }

    public function closeWindow(bool $tellClient) : void{
        $window = $this->window;

        if($window instanceof TradeWindow){
            if($this->quiet){
                $this->pendingTradeClose = ($this->pendingTradeClose ?? false) || $tellClient;
                return;
            }

            $this->pendingTradeClose = null;
        }

        if($window instanceof VirtualContainerWindow){
            if($tellClient){
                $this->detachWindow($window);
                $this->closingVirtualWindow = $window;
                $this->virtualCloseDeadline = $this->session->getServer()->getCurrentTick() + self::VIRTUAL_CLOSE_TIMEOUT_TICKS;
                $this->session->sendDataPacket(new VirtualContainerClosePacket($window->sessionId, VirtualContainerCloseKind::REQUEST, VirtualContainerCloseCause::SERVER_REQUESTED));
                $this->player->updateCursorItemDrag(false);
            }else{
                $this->finishVirtualClose($window, VirtualContainerCloseCause::UNKNOWN, false);
            }

            return;
        }

        if(!$tellClient && $this->closingVirtualWindow !== null){
            $this->finishVirtualClose($this->closingVirtualWindow, VirtualContainerCloseCause::SERVER_REQUESTED, false);
        }

        if($window === null){
            return;
        }

        $this->detachWindow($window);

        if($tellClient){
            $this->session->sendDataPacket(ContainerClosePacket::create($window->getWindowId(), $window->getType(), true));
        }

        $window->onClose();
        $this->player->updateCursorItemDrag(false);
        (new InventoryCloseEvent($this->player, $window))->call();
    }

    private function finishVirtualClose(VirtualContainerWindow $window, VirtualContainerCloseCause $cause, bool $confirm) : void{
        if($this->window === $window){
            $this->detachWindow($window);
        }

        $this->closingVirtualWindow = $window;

        if($this->window === null && $this->player->isConnected()){
            $this->player->moveUIItemsToInventory();
        }

        if($confirm){
            $this->session->sendDataPacket(new VirtualContainerClosePacket($window->sessionId, VirtualContainerCloseKind::CONFIRMED));
        }

        $this->closingVirtualWindow = null;
        (new InventoryCloseEvent($this->player, $window, $cause))->call();
    }

    private function detachWindow(ContainerWindow $window) : void{
        $this->window = null;
        $this->stonecutterRecipeIndex = -1;
        $this->stonecutterSelectionInput = null;

        foreach($window->getParts() as [$inventory]){
            $key = spl_object_id($inventory);

            unset($this->windows[$key], $this->offsets[$key], $this->inventories[$key], $this->stackIds[$key]);
            $inventory->removeListener($this);
        }
    }

    public function setStackId(Inventory $inventory, int $slot, int $stackId) : void{
        $this->stackIds[spl_object_id($inventory)][$slot] = $stackId;
    }

    public function setQuiet(bool $quiet) : void{
        $this->quiet = $quiet;
    }

    public function onSlotChange(Inventory $inventory, int $slot, Item $oldItem) : void{
        $key = spl_object_id($inventory);

        if(!isset($this->windows[$key])){
            return;
        }

        $item = $inventory->getItem($slot);

        if($item->isNull()){
            $this->stackIds[$key][$slot] = 0;
        }elseif($oldItem->isNull() || !$oldItem->canStackWith($item) || $this->getStackId($inventory, $slot) === 0){
            $this->stackIds[$key][$slot] = $this->nextStackId++;
        }

        if($this->quiet || !$this->player->isSpawned()){
            return;
        }

        $this->sendSlotUpdate($this->windows[$key], $slot + $this->offsets[$key], $this->toInstance($inventory, $slot, $item));
        $this->onVisibleChange($inventory, $slot);
    }

    public function onContentChange(Inventory $inventory) : void{
        $key = spl_object_id($inventory);

        if(!isset($this->windows[$key])){
            return;
        }

        $this->stackIds[$key] = [];

        foreach($inventory->getContents() as $slot => $item){
            $this->stackIds[$key][$slot] = $this->nextStackId++;
        }

        if($this->quiet || !$this->player->isSpawned()){
            return;
        }

        $this->sendWindow($this->windows[$key]);
        $this->onVisibleChange($inventory, null);
    }

    public function onRequestChange(Inventory $inventory, int $slot) : void{
        $this->onVisibleChange($inventory, $slot);
    }

    private function addWindow(Inventory $inventory, int $windowId, int $offset = 0, bool $send = true) : void{
        $key = spl_object_id($inventory);
        $this->inventories[$key] = $inventory;
        $this->windows[$key] = $windowId;
        $this->offsets[$key] = $offset;
        $inventory->addListener($this);

        if($send){
            $this->onContentChange($inventory);
            return;
        }

        $this->stackIds[$key] = [];

        foreach($inventory->getContents() as $slot => $item){
            $this->stackIds[$key][$slot] = $this->nextStackId++;
        }
    }

    private function toInstance(Inventory $inventory, int $slot, Item $item) : ItemInstance{
        $instance = $this->session->toItemInstance($item);
        $instance->stackNetworkId = $instance->stack->isEmpty() ? 0 : $this->getStackId($inventory, $slot);
        return $instance;
    }

    private function sendSlotUpdate(int $windowId, int $slot, ItemInstance $item) : void{
        if($windowId === InventoryContentPacket::WINDOW_OFFHAND){
            // Bedrock can ignore a single-slot update for the offhand.
            $this->session->sendDataPacket(InventoryContentPacket::create($windowId, [$item]));
            return;
        }

        // Bedrock can keep an old stack ID when an armor item looks the same.
        if($windowId === InventoryContentPacket::WINDOW_ARMOR && $item->stackNetworkId !== 0){
            $this->session->sendDataPacket(InventorySlotPacket::create($windowId, $slot, ItemInstance::empty()));
        }

        $this->session->sendDataPacket(InventorySlotPacket::create($windowId, $slot, $item));
    }

    /**
     * Sends every slot of a window: all inventories shown in it, one after the other.
     */
    private function sendWindow(int $windowId) : void{
        $items = [];

        foreach($this->inventories as $key => $inventory){
            if($this->windows[$key] !== $windowId){
                continue;
            }

            foreach($inventory->getContents(true) as $slot => $item){
                $items[$this->offsets[$key] + $slot] = $this->toInstance($inventory, $slot, $item);
            }
        }

        ksort($items);
        if($windowId === InventoryContentPacket::WINDOW_ARMOR && array_any($items, static fn(ItemInstance $item) : bool => $item->stackNetworkId !== 0)){
            $this->session->sendDataPacket(InventoryContentPacket::create($windowId, array_fill(0, count($items), ItemInstance::empty())));
        }

        $this->session->sendDataPacket(InventoryContentPacket::create($windowId, array_values($items)));
    }

    /**
     * Other players see the held item and the armor, so changes to those are shown to them too.
     */
    private function onVisibleChange(Inventory $inventory, ?int $slot) : void{
        if($inventory === $this->player->getArmorInventory()){
            $this->player->broadcastArmor();
        }elseif($inventory === $this->player->getOffHandInventory()){
            $this->player->broadcastOffHandItem();
        }elseif($inventory === $this->player->getUIInventory() && ($slot === null || $slot === Player::UI_STONECUTTER_INPUT)){
            $input = $inventory->getItem(Player::UI_STONECUTTER_INPUT);

            if($this->stonecutterSelectionInput !== null && !$this->stonecutterSelectionInput->equals($input, false)){
                $this->setStonecutterRecipeIndex(-1);
            }
        }elseif($inventory === $this->player->getInventory() && ($slot === null || $slot === $this->player->getInventory()->getHeldSlot())){
            $this->player->broadcastHeldItem();
        }
    }
}