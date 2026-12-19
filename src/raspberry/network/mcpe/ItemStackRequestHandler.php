<?php

declare(strict_types=1);

namespace raspberry\network\mcpe;

use raspberry\block\BlockIds;
use raspberry\block\entity\Furnace;
use raspberry\block\entity\Crafter;
use raspberry\block\entity\BrewingStand;

use raspberry\crafting\FurnaceData;
use raspberry\crafting\CraftingRecipe;
use raspberry\crafting\CopyingRecipe;
use raspberry\crafting\FireworkRecipe;
use raspberry\crafting\ShieldDecorationRecipe;
use raspberry\crafting\CartographyRecipe;
use raspberry\crafting\DecoratedPotRecipe;
use raspberry\crafting\RecipeIngredient;
use raspberry\crafting\ShulkerBoxDyeRecipe;

use raspberry\entity\object\ExperienceOrb;
use raspberry\entity\Rideable;

use raspberry\event\inventory\SlotChange;
use raspberry\event\inventory\CraftItemEvent;
use raspberry\event\inventory\InventoryTransactionEvent;
use raspberry\event\player\PlayerDropItemEvent;

use raspberry\inventory\Inventory;
use raspberry\inventory\MountInventory;
use raspberry\inventory\TradeOffer;
use raspberry\inventory\ArmorInventory;
use raspberry\inventory\PlayerInventory;

use raspberry\item\Item;
use raspberry\item\ItemIds;
use raspberry\item\enchantment\Enchantment;

use raspberry\network\mcpe\protocol\ItemStackRequestPacket;
use raspberry\network\mcpe\protocol\ItemStackResponsePacket;
use raspberry\network\mcpe\protocol\types\inventory\ContainerIds;
use raspberry\network\mcpe\protocol\types\inventory\ItemStackRequest;
use raspberry\network\mcpe\protocol\types\inventory\ItemStackResponse;
use raspberry\network\mcpe\protocol\types\inventory\StackRequestAction;
use raspberry\network\mcpe\protocol\types\inventory\StackRequestSlot;

use raspberry\player\Achievements;
use raspberry\player\Player;
use raspberry\player\GameMode;

use raspberry\Server;

use raspberry\world\map\MapData;

use OverflowException;
use UnexpectedValueException;

use Symfony\Component\Filesystem\Exception\IOExceptionInterface;

use function array_key_first;
use function array_map;
use function array_values;
use function count;
use function in_array;
use function min;
use function preg_match;
use function spl_object_id;

class ItemStackRequestHandler{

    /** how many past requests are remembered for the stack IDs the client names after them */
    private const int REMEMBERED_REQUESTS = 32;

    /** items allowed in the offhand */
    private const array OFFHAND_ITEMS = [
        ItemIds::SHIELD,
        ItemIds::TOTEM_OF_UNDYING,
        ItemIds::ARROW,
        ItemIds::FIREWORK_ROCKET,
        ItemIds::NAUTILUS_SHELL,
        ItemIds::FILLED_MAP,
        ItemIds::EMPTY_MAP
    ];

    private NetworkSession $session;

    private Player $player;

    private InventoryManager $inventoryManager;

    private int $requestId = 0;

    /** @var array<string, array{Inventory, int, Item, int}> */
    private array $changes = [];

    /** @var array<int, array<int, array{int, int, int, string, int}>> */
    private array $responseSlots = [];

    /** @var array<int, array<string, int>> */
    private array $requestStacks = [];

    /** @var list<Item> items the running request drops, thrown once it succeeded */
    private array $drops = [];

    /** what the running request made (crafted or taken from the creative menu), not in any slot yet */
    private ?Item $created = null;

    /** how many of $created are left; can be more than a stack after shift-click crafting */
    private int $createdCount = 0;

    private bool $createdFromRecipe = false;

    /** @var array<string, true> */
    private array $craftedAchievements = [];

    /** @var list<array{Item, int}> outputs of a recipe with more than one, waiting for a create action */
    private array $pendingResults = [];

    /** whether a work block made something in the running request */
    private bool $madeResult = false;

    private bool $mustTakeResult = false;

    /** @var array<string, array{Inventory, int}> slots sent whole after the responses */
    private array $resync = [];

    /** the 3x3 grid of a crafting table instead of the 2x2 grid of the inventory */
    private bool $largeGrid = false;

    /** @var list<string> text sent with the running request */
    private array $filterStrings = [];

    private WorkBlockRequests $workBlocks;

    /** @var array{TradeWindow, TradeOffer, int}|null */
    private ?array $pendingTrade = null;

    private bool $refreshTradeOffers = false;

    private ?MapData $newMap = null;

    /** @var array{MapData, bool}|null */
    private ?array $cartographyResult = null;

    /** @var array<int, array{MapData, bool}> */
    private array $cartographyUpdates = [];

    public function __construct(NetworkSession $session, Player $player, InventoryManager $inventoryManager){
        $this->session = $session;
        $this->player = $player;
        $this->inventoryManager = $inventoryManager;
        $this->workBlocks = new WorkBlockRequests($this, $session, $player);
    }

    /**
     * Uses the 3x3 grid of a crafting table, while one is open.
     */
    public function setLargeGrid(bool $largeGrid) : void{
        $this->largeGrid = $largeGrid;
    }

    public function handle(ItemStackRequestPacket $packet) : void{
        $this->handleRequests($packet->requests);
    }

    /**
     * @param list<ItemStackRequest> $requests
     */
    public function handleRequests(array $requests) : void{
        $responses = [];

        foreach($requests as $request){
            $responses[] = $this->handleRequest($request);
        }

        $this->session->sendDataPacket(ItemStackResponsePacket::create($responses));

        foreach($this->resync as [$inventory, $slot]){
            $this->inventoryManager->sendSlot($inventory, $slot);
        }

        $this->resync = [];

        foreach($this->cartographyUpdates as [$map, $locator]){
            $this->session->getServer()->getMapManager()->sendMap($this->player, $map, $locator);
        }

        $this->cartographyUpdates = [];

        if($this->refreshTradeOffers){
            $this->inventoryManager->sendTradeOffers();
            $this->refreshTradeOffers = false;
        }

        $this->workBlocks->updateEnchantOffers();
    }

    /**
     * Changes a work block slot (anvil, loom...) as part of the running request.
     */
    public function setUIItem(int $containerId, int $uiSlot, Item $item) : void{
        $this->setItem(new StackRequestSlot($containerId, null, $uiSlot, 0), $item);
    }

    /**
     * Puts what a work block made into the created output slot.
     */
    public function createResult(Item $item) : void{
        $this->checkCraftResult();
        $this->created = (clone $item)->setCount(1);
        $this->createdCount = $item->getCount();
        $this->createdFromRecipe = false;
        $this->madeResult = true;
    }

    private function handleRequest(ItemStackRequest $request) : ItemStackResponse{
        $this->requestId = $request->requestId;
        $this->changes = [];
        $this->responseSlots = [];
        $this->drops = [];
        $this->created = null;
        $this->createdCount = 0;
        $this->createdFromRecipe = false;
        $this->craftedAchievements = [];
        $this->pendingResults = [];
        $this->madeResult = false;
        $this->mustTakeResult = false;
        $this->requestStacks[$request->requestId] = [];
        $this->filterStrings = $request->filterStrings;

        while(count($this->requestStacks) > self::REMEMBERED_REQUESTS){
            unset($this->requestStacks[array_key_first($this->requestStacks)]);
        }

        $this->inventoryManager->setQuiet(true);

        try{
            foreach($request->actions as $action){
                $this->handleAction($action);
            }

            $this->checkCraftResult();

            if($this->workBlocks->hasPendingAnvilUse() && $this->createdCount !== 0){
                throw new UnexpectedValueException("An anvil request must take the result");
            }

            $this->callTransactionEvent();

            if($this->pendingTrade !== null){
                [$window, $offer, $times] = $this->pendingTrade;

                if($this->inventoryManager->getWindow() !== $window || $this->inventoryManager->isTradeClosing() ||
                    !$this->inventoryManager->canUseTrade($window->getActor()) || !$offer->recordTrade($times)){
                    throw new UnexpectedValueException("The trade is no longer available");
                }
            }

            if($this->newMap !== null){
                try{
                    $this->session->getServer()->getMapManager()->storeNewMap($this->newMap);
                }catch(IOExceptionInterface $exception){
                    throw new UnexpectedValueException("Cannot save the cartography table's map", 0, $exception);
                }
            }

            if($this->cartographyResult !== null){
                [$map, $locator] = $this->cartographyResult;
                $this->cartographyUpdates[$map->id] = [$map, $locator];
            }

            $response = new ItemStackResponse(ItemStackResponse::STATUS_OK, $request->requestId, array_map(array_values(...), $this->responseSlots));
            $this->collectFurnaceExperience();

            foreach($this->changes as $key => [$inventory, $index]){
                if($inventory instanceof ArmorInventory ||
                    ($this->madeResult && ($inventory !== $this->player->getUIInventory() || $index === Player::UI_CURSOR))){
                    $this->resync[$key] = [$inventory, $index];
                }
            }

            $this->workBlocks->onRequestDone(true);
            $this->collectBrewedPotion();

            foreach($this->craftedAchievements as $achievement => $_){
                $this->player->awardAchievement($achievement);
            }
        }catch(UnexpectedValueException $exception){
            $this->undo();
            foreach($this->changes as $key => [$inventory, $index]){
                $this->resync[$key] = [$inventory, $index];
            }
            $this->workBlocks->onRequestDone(false);
            $this->drops = [];
            $this->session->getServer()->getLogger()->debug("Rejected inventory request {$request->requestId} of {$this->player->getName()}: " . $exception->getMessage());
            $response = new ItemStackResponse(ItemStackResponse::STATUS_ERROR, $request->requestId);
        }finally{
            $this->created = null;
            $this->newMap = null;
            $this->pendingTrade = null;
            $this->cartographyResult = null;
            $this->pendingResults = [];
            $this->mustTakeResult = false;
            $this->inventoryManager->setQuiet(false);
        }

        foreach($this->changes as [$inventory, $slot]){
            $this->inventoryManager->onRequestChange($inventory, $slot);
        }

        foreach($this->drops as $item){
            $this->player->dropItem($item)?->recordThrower($this->player);
        }

        $this->changes = [];
        $this->drops = [];
        return $response;
    }

    /**
     * @throws UnexpectedValueException
     */
    private function handleAction(StackRequestAction $action) : void{
        if($this->workBlocks->handleAction($action, $this->filterStrings)){
            return;
        }

        match($action->type){
            StackRequestAction::TAKE, StackRequestAction::PLACE => $this->transfer($this->slot($action->source), $this->slot($action->destination), $action->count),
            StackRequestAction::SWAP => $this->swap($this->slot($action->source), $this->slot($action->destination)),
            StackRequestAction::DESTROY => $this->destroy($this->slot($action->source), $action->count),
            StackRequestAction::CRAFT_CREATIVE => $this->craftCreative($action->creativeItemId),
            StackRequestAction::CRAFT_RECIPE => $this->craftRecipe($action->recipeNetworkId, $action->timesCrafted, false),
            StackRequestAction::CRAFT_RECIPE_AUTO => $this->craftRecipe($action->recipeNetworkId, $action->timesCrafted, true),
            StackRequestAction::CRAFT_RECIPE_OPTIONAL => $this->craftRecipe($action->recipeNetworkId, 1, false),
            StackRequestAction::CREATE => $this->create($action->resultsSlot),
            StackRequestAction::CONSUME, StackRequestAction::CRAFT_RESULTS_DEPRECATED => null,
            StackRequestAction::MINE_BLOCK => $this->setItem($action->source ?? throw new UnexpectedValueException("Missing slot"), $this->getItem($action->source)),
            StackRequestAction::DROP => $this->drop($this->slot($action->source), $action->count),
            default => throw new UnexpectedValueException("Inventory action {$action->type} is not supported")
        };
    }

    private function transfer(StackRequestSlot $from, StackRequestSlot $to, int $count) : void{
        if($to->containerId === ContainerIds::CREATED_OUTPUT){
            throw new UnexpectedValueException("Items cannot be put into the created output slot");
        }

        $this->checkBound($from);

        $fromCreated = $from->containerId === ContainerIds::CREATED_OUTPUT;
        if($fromCreated){
            $count = min($count, $this->createdCount);
        }elseif($this->resolve($from) === $this->resolve($to)){
            throw new UnexpectedValueException("Cannot move a stack into its own slot");
        }

        $source = $fromCreated ? $this->takeCreated($count) : $this->getItem($from);
        $destination = $this->getItem($to);

        if($count < 1 || $source->isNull() || $source->getCount() < $count){
            throw new UnexpectedValueException("Cannot take {$count} items from a slot holding " . $source->getCount());
        }

        if(!$destination->isNull() && !$destination->canStackWith($source)){
            throw new UnexpectedValueException("Cannot put " . $source->getId() . " onto " . $destination->getId());
        }

        $moved = (clone $source)->setCount($destination->getCount() + $count);
        $this->checkFits($to, $moved);

        if($moved->getCount() > $moved->getMaxStackSize()){
            throw new UnexpectedValueException("The stack would hold more than " . $moved->getMaxStackSize());
        }

        $stackId = null;
        if(!$fromCreated){
            if($destination->isNull() && $source->getCount() === $count){
                $stackId = $this->getStackId($from);
            }

            $this->setItem($from, (clone $source)->setCount($source->getCount() - $count));
        }

        $this->setItem($to, $moved, $stackId);
    }

    private function drop(StackRequestSlot $slot, int $count) : void{
        if($slot->containerId === ContainerIds::CREATED_OUTPUT){
            $this->drops[] = $this->takeCreated($count);
            return;
        }

        $this->checkBound($slot);

        $item = $this->getItem($slot);

        if($count < 1 || $item->getCount() < $count){
            throw new UnexpectedValueException("Cannot drop {$count} items from a slot holding " . $item->getCount());
        }

        $event = new PlayerDropItemEvent($this->player, (clone $item)->setCount($count));
        $event->call();

        if($event->isCancelled()){
            throw new UnexpectedValueException("A plugin kept the item from being dropped");
        }

        $this->setItem($slot, (clone $item)->setCount($item->getCount() - $count));
        $this->drops[] = $event->getItem();
    }

    private function swap(StackRequestSlot $a, StackRequestSlot $b) : void{
        $first = $this->getItem($a);
        $second = $this->getItem($b);

        if($a->containerId === ContainerIds::CREATED_OUTPUT || $b->containerId === ContainerIds::CREATED_OUTPUT){
            throw new UnexpectedValueException("Items cannot be swapped with the created output slot");
        }

        $this->checkBound($a);
        $this->checkBound($b);
        $this->checkFits($a, $second);
        $this->checkFits($b, $first);

        $firstId = $this->getStackId($a);
        $secondId = $this->getStackId($b);
        $this->setItem($a, $second, $secondId);
        $this->setItem($b, $first, $firstId);
    }

    private function destroy(StackRequestSlot $slot, int $count) : void{
        if($this->player->getGameMode() !== GameMode::CREATIVE){
            throw new UnexpectedValueException("Only creative players can delete items");
        }

        if($slot->containerId === ContainerIds::CREATED_OUTPUT){
            $this->takeCreated($count, false);
            return;
        }

        $item = $this->getItem($slot);

        if($count < 1 || $item->getCount() < $count){
            throw new UnexpectedValueException("Cannot delete {$count} items from a slot holding " . $item->getCount());
        }

        $this->setItem($slot, (clone $item)->setCount($item->getCount() - $count));
    }

    private function craftCreative(int $creativeItemId) : void{
        $this->checkCraftResult();

        if($this->player->getGameMode() !== GameMode::CREATIVE){
            throw new UnexpectedValueException("Only creative players can take creative items");
        }

        $item = Server::getInstance()->getCreativeItem($creativeItemId) ?? throw new UnexpectedValueException("There is no creative item {$creativeItemId}");

        $this->created = $item->setCount(1);
        $this->createdCount = $item->getMaxStackSize();
        $this->createdFromRecipe = false;
    }

    /**
     * Plugins see every slot the request changed. Cancelling it undoes the whole request.
     *
     * @throws UnexpectedValueException
     */
    private function callTransactionEvent() : void{
        if(($this->changes === [] && $this->drops === []) || !InventoryTransactionEvent::hasHandlers()){
            return;
        }

        $changes = [];

        foreach($this->changes as [$inventory, $index, $before]){
            $changes[] = new SlotChange($inventory, $index, $before, $inventory->getItem($index));
        }

        $event = new InventoryTransactionEvent($this->player, $changes, $this->drops);
        $event->call();

        if($event->isCancelled()){
            throw new UnexpectedValueException("A plugin cancelled the request");
        }
    }

    private function craftRecipe(int $networkId, int $times, bool $auto) : void{
        $this->checkCraftResult();
        $window = $this->inventoryManager->getWindow();

        if($window instanceof TradeWindow){
            $this->trade($window, $networkId, $times);
            return;
        }

        $recipe = Server::getInstance()->getCraftingManager()->getCraftingRecipe($networkId) ?? throw new UnexpectedValueException("There is no crafting recipe {$networkId}");

        if($recipe->getBlock() !== $this->workBlocks->getRecipeBlock()){
            throw new UnexpectedValueException("Recipe {$recipe->getId()} needs a " . $recipe->getBlock());
        }

        if($recipe instanceof CartographyRecipe){
            $this->cartograph($recipe);
            return;
        }

        $outputs = null;

        if($recipe instanceof CopyingRecipe){
            //The occupied blank slots determine the number of copies in one craft.
            $times = 1;
            [$offset, $size] = $this->getCraftingGrid();
            $outputs = $recipe->getCraftedOutput($this->readCraftingGrid($offset, $size));

            if($outputs === []){
                throw new UnexpectedValueException("The crafting grid does not hold recipe {$recipe->getId()}");
            }
        }elseif($times < 1){
            throw new UnexpectedValueException("A recipe must be crafted at least once");
        }

        if($recipe instanceof ShulkerBoxDyeRecipe){
            $this->craftShulkerBox($recipe, $times, $auto);
            return;
        }

        if($recipe instanceof FireworkRecipe || $recipe instanceof ShieldDecorationRecipe){
            if($this->createdCount !== 0 || $this->pendingResults !== []){
                throw new UnexpectedValueException("Take the previous crafting result before crafting " . $recipe->getId());
            }

            $outputs = $this->consumeGrid($recipe, $times);
            $this->callCraftEvent($recipe, $times, $outputs);
            $result = $outputs[0];
            $this->pendingResults[] = [clone $result, $result->getCount() * $times];
            $this->create(0);
            $this->madeResult = true;
            $this->mustTakeResult = true;
            return;
        }

        $this->callCraftEvent($recipe, $times, $outputs);

        if($recipe instanceof CopyingRecipe){
            if($this->createdCount !== 0 || $this->pendingResults !== []){
                throw new UnexpectedValueException("Take the previous crafting result before copying");
            }

            $output = $this->consumeGrid($recipe, $times);
            $this->createResult($output[0] ?? throw new UnexpectedValueException("There is no copy to take"));
            $this->mustTakeResult = true;
            return;
        }

        $output = $recipe->getOutput();

        if($recipe->getBlock() !== CraftingRecipe::BLOCK_CRAFTING_TABLE){
            $this->consumeWorkBlock($recipe, $times);
        }elseif($auto && !$recipe instanceof DecoratedPotRecipe){
            if(!$this->player->getRecipeBook()->isUnlocked($recipe)){
                throw new UnexpectedValueException("Recipe {$recipe->getId()} is not unlocked");
            }

            $this->consumeAnywhere($recipe, $times);
        }else{
            $output = $this->consumeGrid($recipe, $times);
        }

        foreach($output as $item){
            $this->pendingResults[] = [$item, $item->getCount() * $times];
        }

        //with one output it goes straight to the created output slot, with more the client picks
        if(count($this->pendingResults) === 1){
            $this->create(0);
        }
    }

    private function trade(TradeWindow $window, int $networkId, int $times) : void{
        $this->refreshTradeOffers = true;
        $offer = $window->getOffer($networkId);

        if($this->pendingTrade !== null || $this->createdCount !== 0 || $this->pendingResults !== [] || $offer === null ||
            !$offer->canTrade($times) || $this->inventoryManager->isTradeClosing() ||
            !$this->inventoryManager->canUseTrade($window->getActor())){
            throw new UnexpectedValueException("The trade is unavailable");
        }

        $ui = $this->player->getUIInventory();
        $slots = $ui->isSlotEmpty(Player::UI_TRADE_INPUT_ONE) && !$ui->isSlotEmpty(Player::UI_LEGACY_TRADE_INPUT_ONE) ?
            [[ContainerIds::TRADE_INPUT_ONE, Player::UI_LEGACY_TRADE_INPUT_ONE], [ContainerIds::TRADE_INPUT_TWO, Player::UI_LEGACY_TRADE_INPUT_TWO]] :
            [[ContainerIds::TRADE_TWO_INPUT_ONE, Player::UI_TRADE_INPUT_ONE], [ContainerIds::TRADE_TWO_INPUT_TWO, Player::UI_TRADE_INPUT_TWO]];
        $costs = [$offer->getFirstCost(), $offer->getSecondCost()];

        foreach($slots as $index => [$container, $slot]){
            $cost = $costs[$index];
            $input = $ui->getItem($slot);

            if($cost === null){
                if(!$input->isNull()){
                    throw new UnexpectedValueException("This trade uses one payment slot");
                }

                continue;
            }

            $count = $cost->getCount() * $times;
            if(!$cost->canStackWith($input) || $input->getCount() < $count){
                throw new UnexpectedValueException("The merchant is missing its payment");
            }

            $this->setUIItem($container, $slot, $input->setCount($input->getCount() - $count));
        }

        $result = $offer->getResult();
        $this->createResult($result);
        $this->createdCount = $result->getCount() * $times;
        $this->mustTakeResult = true;
        $this->pendingTrade = [$window, $offer, $times];
    }

    private function cartograph(CartographyRecipe $recipe) : void{
        if($this->cartographyResult !== null || $this->createdCount !== 0 || $this->pendingResults !== []){
            throw new UnexpectedValueException("The cartography table makes one result at a time");
        }

        [$x, $y, $z] = $this->inventoryManager->getWindow()->getPositions()[0];
        $world = $this->player->getWorld();

        if(!$world->isChunkLoaded($x >> 4, $z >> 4) || $world->getBlock($x, $y, $z)->getName() !== BlockIds::CARTOGRAPHY_TABLE){
            throw new UnexpectedValueException("The cartography table is no longer usable");
        }

        $ui = $this->player->getUIInventory();
        $input = $ui->getItem(Player::UI_CARTOGRAPHY_INPUT);
        $additional = $ui->getItem(Player::UI_CARTOGRAPHY_ADDITIONAL);
        [$mapIngredient, $material] = $recipe->getIngredients();

        if($input->isNull() || $additional->isNull() || !$mapIngredient->matches($input) || !$material->matches($additional)){
            throw new UnexpectedValueException("The cartography table does not hold recipe {$recipe->getId()}");
        }

        $id = MapData::getIdFromItem($input);
        $maps = $this->session->getServer()->getMapManager();
        $map = $id === null ? null : $maps->getMap($id);

        if($map === null){
            throw new UnexpectedValueException("The input map does not exist");
        }

        $result = clone $input;
        $locator = $result->getExtraTags()->getByte("map_display_players", 0) !== 0;

        if($recipe->getId() === CartographyRecipe::CLONE){
            $result->setCount(2);
        }else{
            try{
                $map = $maps->prepareCartographyMap($map, $recipe->getId() === CartographyRecipe::LOCK);
            }catch(OverflowException $exception){
                throw new UnexpectedValueException($exception->getMessage(), 0, $exception);
            }

            $this->newMap = $map;
            $result->setCount(1)->getExtraTags()
                ->setLong("map_uuid", $map->id)
                ->setInt("map_name_index", $map->id);
        }

        $this->callCraftEvent($recipe, 1, [$result]);

        if(!$input->equals($ui->getItem(Player::UI_CARTOGRAPHY_INPUT)) || !$additional->equals($ui->getItem(Player::UI_CARTOGRAPHY_ADDITIONAL))){
            throw new UnexpectedValueException("The cartography inputs changed");
        }

        $this->consumeWorkBlock($recipe, 1);
        $this->createResult($result);
        $this->mustTakeResult = true;
        $this->cartographyResult = [$map, $locator];
    }

    private function craftShulkerBox(ShulkerBoxDyeRecipe $recipe, int $times, bool $auto) : void{
        if($this->createdCount !== 0 || $this->pendingResults !== []){
            throw new UnexpectedValueException("Take the previous crafting result before dyeing a shulker box");
        }

        if($auto){
            if(!$this->player->getRecipeBook()->isUnlocked($recipe)){
                throw new UnexpectedValueException("Recipe {$recipe->getId()} is not unlocked");
            }

            $boxes = $this->consumeAnywhere($recipe, $times, $recipe->getBoxIngredient());
            $outputs = array_map($recipe->dye(...), $boxes);
        }else{
            if($times !== 1){
                throw new UnexpectedValueException("Only one shulker box can be dyed at a time in the grid");
            }

            $outputs = $this->consumeGrid($recipe, 1);
        }

        $this->callCraftEvent($recipe, $times, $outputs);
        $this->pendingResults = array_map(static fn(Item $item) : array => [$item, 1], $outputs);
        $this->create(0);
        $this->madeResult = true;
        $this->mustTakeResult = true;
    }

    /** @param list<Item>|null $outputs */
    private function callCraftEvent(CraftingRecipe $recipe, int $times, ?array $outputs) : void{
        $event = new CraftItemEvent($this->player, $recipe, $times, $outputs);
        $event->call();

        if($event->isCancelled()){
            throw new UnexpectedValueException("A plugin cancelled crafting {$recipe->getId()}");
        }
    }

    /**
     * Moves one output of the crafted recipe to the created output slot.
     */
    private function create(int $resultsSlot) : void{
        if($this->mustTakeResult && $resultsSlot === 0){
            // A recipe preserving item data already staged the next result.
            return;
        }

        $this->checkCraftResult();
        [$item, $count] = $this->pendingResults[$resultsSlot] ?? throw new UnexpectedValueException("There is no crafting result {$resultsSlot}");
        unset($this->pendingResults[$resultsSlot]);

        $this->created = $item->setCount(1);
        $this->createdCount = $count;
        $this->createdFromRecipe = true;
    }

    /** @return list<Item> */
    private function consumeGrid(CraftingRecipe $recipe, int $times) : array{
        [$offset, $size] = $this->getCraftingGrid();
        $grid = $this->readCraftingGrid($offset, $size);
        $matched = $recipe->match($grid, $size, $times) ?? throw new UnexpectedValueException("The crafting grid does not hold recipe {$recipe->getId()} x{$times}");
        $output = $recipe->getCraftedOutput($grid);

        foreach($matched as $index => $ingredient){
            $item = $grid[$index];
            $this->setItem(new StackRequestSlot(ContainerIds::CRAFTING_INPUT, null, $offset + $index, 0), $item->setCount($item->getCount() - $ingredient->getCount() * $times));
        }

        return $output;
    }

    /** @return list<Item> */
    private function readCraftingGrid(int $offset, int $size) : array{
        $ui = $this->player->getUIInventory();
        $grid = [];

        for($index = 0; $index < $size * $size; ++$index){
            $grid[] = $ui->getItem($offset + $index);
        }

        return $grid;
    }

    /**
     * Takes the ingredients of a stonecutter or cartography table recipe from its input slots.
     */
    private function consumeWorkBlock(CraftingRecipe $recipe, int $times) : void{
        $slots = $this->workBlocks->getRecipeSlots();
        $left = $slots;

        foreach($recipe->getIngredients() as $ingredient){
            $needed = $ingredient->getCount() * $times;

            foreach($left as $key => [$containerId, $uiSlot]){
                $item = $this->player->getUIInventory()->getItem($uiSlot);

                if($ingredient->matches($item) && $item->getCount() >= $needed){
                    $this->setUIItem($containerId, $uiSlot, (clone $item)->setCount($item->getCount() - $needed));
                    unset($left[$key]);
                    continue 2;
                }
            }

            throw new UnexpectedValueException("The input slots do not hold recipe {$recipe->getId()} x{$times}");
        }

        foreach($left as [, $uiSlot]){
            if(!$this->player->getUIInventory()->getItem($uiSlot)->isNull()){
                throw new UnexpectedValueException("Recipe {$recipe->getId()} does not use the item in slot {$uiSlot}");
            }
        }
    }

    /**
     * Takes every ingredient from the crafting grid first, then from the inventory.
     *
     * @return list<Item> one item for each unit taken of the requested ingredient
     */
    private function consumeAnywhere(CraftingRecipe $recipe, int $times, ?RecipeIngredient $collect = null) : array{
        [$offset, $size] = $this->getCraftingGrid();
        $slots = [];

        for($index = 0; $index < $size * $size; ++$index){
            $slots[] = new StackRequestSlot(ContainerIds::CRAFTING_INPUT, null, $offset + $index, 0);
        }

        for($index = 0; $index < PlayerInventory::SIZE; ++$index){
            $slots[] = new StackRequestSlot(ContainerIds::COMBINED_HOTBAR_AND_INVENTORY, null, $index, 0);
        }

        $collected = [];

        foreach($recipe->getIngredients() as $ingredient){
            $needed = $ingredient->getCount() * $times;

            foreach($slots as $slot){
                $item = $this->getItem($slot);

                if(!$ingredient->matches($item)){
                    continue;
                }

                $taken = min($needed, $item->getCount());

                if($ingredient === $collect){
                    for($index = 0; $index < $taken; ++$index){
                        $collected[] = (clone $item)->setCount(1);
                    }
                }

                $this->setItem($slot, $item->setCount($item->getCount() - $taken));
                $needed -= $taken;

                if($needed === 0){
                    break;
                }
            }

            if($needed > 0){
                throw new UnexpectedValueException("Not enough items for recipe {$recipe->getId()} x{$times}");
            }
        }

        return $collected;
    }

    /**
     * Takes items out of the created output slot.
     */
    private function takeCreated(int $count, bool $collect = true) : Item{
        if($this->created === null || $count < 1 || $count > $this->createdCount){
            throw new UnexpectedValueException("Cannot take {$count} items from the created output, it holds {$this->createdCount}");
        }

        if($collect && $this->createdFromRecipe){
            foreach(Achievements::forCraftedItem($this->created->getId()) as $achievement){
                $this->craftedAchievements[$achievement] = true;
            }
        }

        $taken = (clone $this->created)->setCount($count);
        $this->createdCount -= $count;

        if($this->mustTakeResult && $this->createdCount === 0){
            $this->mustTakeResult = false;

            if($this->pendingResults !== []){
                $this->create(array_key_first($this->pendingResults));
                $this->mustTakeResult = true;
            }
        }

        return $taken;
    }

    private function checkCraftResult() : void{
        if($this->mustTakeResult){
            throw new UnexpectedValueException("The crafting request must take its entire result");
        }
    }

    /**
     * @return array{int, int} first UI slot of the crafting grid, and its width
     */
    private function getCraftingGrid() : array{
        return $this->largeGrid ? [Player::UI_CRAFTING_LARGE, 3] : [Player::UI_CRAFTING_SMALL, 2];
    }

    /**
     * Taking from a furnace's output gives the player the experience it stored.
     */
    private function collectFurnaceExperience() : void{
        $furnace = $this->inventoryManager->getWindow()?->getEntity();

        if(!$furnace instanceof Furnace){
            return;
        }

        $inventory = $furnace->getInventory();
        $before = $this->changes[self::key($inventory, Furnace::SLOT_OUTPUT)][2] ?? null;

        if($before !== null && $before->getCount() > $inventory->getItem(Furnace::SLOT_OUTPUT)->getCount()){
            ExperienceOrb::award($this->player->getWorld(), $this->player->getPosition(), $furnace->collectExperience());
            Achievements::onSmeltedItem($this->player, $before->getId());
        }
    }

    private function collectBrewedPotion() : void{
        $stand = $this->inventoryManager->getWindow()?->getEntity();

        if(!$stand instanceof BrewingStand){
            return;
        }

        $inventory = $stand->getInventory();

        foreach(BrewingStand::POTION_SLOTS as $slot){
            $before = $this->changes[self::key($inventory, $slot)][2] ?? null;

            if($before !== null && in_array($before->getId(), [ItemIds::POTION, ItemIds::SPLASH_POTION, ItemIds::LINGERING_POTION], true) && !$before->equals($inventory->getItem($slot))){
                $this->player->awardAchievement(Achievements::BREW_POTION);
                return;
            }
        }
    }

    private function checkBlockSlot(StackRequestSlot $slot, Item $item) : void{
        $window = $this->inventoryManager->getWindow();
        $resolved = $window?->resolve($slot->containerId, $slot->slot);
        $entity = $window?->getEntity();

        if($resolved === null){
            return;
        }

        [$inventory, $index] = $resolved;

        if($inventory instanceof MountInventory && !$inventory->accepts($index, $item)){
            throw new UnexpectedValueException($item->getId() . " cannot go in mount equipment slot {$index}");
        }

        $fits = match(true){
            $entity instanceof Furnace => match($index){
                Furnace::SLOT_OUTPUT => false,
                Furnace::SLOT_FUEL => FurnaceData::getBurnTicks($item) > 0 || $item->getId() === ItemIds::BUCKET,
                default => true
            },
            $entity instanceof BrewingStand => match(true){
                $index === BrewingStand::SLOT_FUEL => $item->getId() === ItemIds::BLAZE_POWDER,
                $index === BrewingStand::SLOT_REAGENT => $this->session->getServer()->getCraftingManager()->isBrewingReagent($item),
                default => $item->getCount() === 1 && in_array($item->getId(), [ItemIds::POTION, ItemIds::SPLASH_POTION, ItemIds::LINGERING_POTION, ItemIds::GLASS_BOTTLE], true)
            },
            $entity instanceof Crafter => !$entity->isSlotDisabled($index),
            default => true
        };

        if(!$fits){
            throw new UnexpectedValueException($item->getId() . " cannot go in slot {$index} of " . $entity?->getSaveId());
        }
    }

    public static function canEquipOffhand(Item $item) : bool{
        return $item->isNull() || in_array($item->getId(), self::OFFHAND_ITEMS, true);
    }

    private function checkFits(StackRequestSlot $slot, Item $item) : void{
        if($item->isNull()){
            return;
        }

        $this->checkBlockSlot($slot, $item);

        if($slot->containerId === ContainerIds::ARMOR){
            if($item->getCount() > 1 || !self::isArmorFor($slot->slot, $item->getId())){
                throw new UnexpectedValueException($item->getId() . " cannot go in armor slot {$slot->slot}");
            }
        }elseif($slot->containerId === ContainerIds::SHULKER_BOX && preg_match('/^minecraft:\w+_shulker_box$/D', $item->getId()) === 1){
            throw new UnexpectedValueException("A shulker box cannot hold a shulker box");
        }elseif($slot->containerId === ContainerIds::OFFHAND && !self::canEquipOffhand($item)){
            throw new UnexpectedValueException($item->getId() . " cannot go in the offhand");
        }
    }

    private function checkBound(StackRequestSlot $slot) : void{
        if($slot->containerId === ContainerIds::ARMOR && $this->player->getGameMode() !== GameMode::CREATIVE && $this->getItem($slot)->getEnchantmentLevel(Enchantment::BINDING) > 0){
            throw new UnexpectedValueException("Curse of binding keeps " . $this->getItem($slot)->getId() . " on");
        }
    }

    private static function isArmorFor(int $slot, string $id) : bool{
        return ArmorInventory::getSlotFor($id) === $slot;
    }

    /**
     * @return array{Inventory, int}
     */
    private function resolve(StackRequestSlot $slot) : array{
        $player = $this->player;

        $resolved = match($slot->containerId){
            ContainerIds::HOTBAR => $slot->slot < PlayerInventory::HOTBAR_SIZE ? [$player->getInventory(), $slot->slot] : null,
            ContainerIds::INVENTORY, ContainerIds::COMBINED_HOTBAR_AND_INVENTORY => $slot->slot < PlayerInventory::SIZE ? [$player->getInventory(), $slot->slot] : null,
            ContainerIds::ARMOR => $slot->slot < 4 ? [$player->getArmorInventory(), $slot->slot] : null,
            ContainerIds::OFFHAND => $slot->slot <= 1 ? [$player->getOffHandInventory(), 0] : null,
            ContainerIds::CURSOR => $slot->slot === Player::UI_CURSOR ? [$player->getUIInventory(), Player::UI_CURSOR] : null,
            ContainerIds::CRAFTING_INPUT => $this->isCraftingSlot($slot->slot) ? [$player->getUIInventory(), $slot->slot] : null,
            ContainerIds::VIRTUAL_CONTAINER => $slot->dynamicContainerId === null ?
                $this->inventoryManager->getWindow()?->resolve($slot->containerId, $slot->slot) : null,
            ContainerIds::TRADE_INPUT_ONE, ContainerIds::TRADE_INPUT_TWO,
            ContainerIds::TRADE_TWO_INPUT_ONE, ContainerIds::TRADE_TWO_INPUT_TWO => $this->resolveTradeSlot($slot),
            ContainerIds::HORSE_EQUIP => $this->resolveMountSlot($slot),
            ContainerIds::LEVEL_ENTITY,
            ContainerIds::CRAFTER,
            ContainerIds::SHULKER_BOX,
            ContainerIds::BARREL,
            ContainerIds::FURNACE_INGREDIENT,
            ContainerIds::BLAST_FURNACE_INGREDIENT,
            ContainerIds::SMOKER_INGREDIENT,
            ContainerIds::FURNACE_FUEL,
            ContainerIds::FURNACE_RESULT,
            ContainerIds::BREWING_STAND_INPUT,
            ContainerIds::BREWING_STAND_RESULT,
            ContainerIds::BREWING_STAND_FUEL => $this->inventoryManager->getWindow()?->resolve($slot->containerId, $slot->slot),
            default => $this->resolveWorkBlock($slot)
        };

        return $resolved ?? throw new UnexpectedValueException("Container {$slot->containerId} slot {$slot->slot} cannot be used");
    }

    /**
     * @return array{Inventory, int}|null
     */
    private function resolveWorkBlock(StackRequestSlot $slot) : ?array{
        $uiSlot = $this->workBlocks->resolveSlot($slot->containerId, $slot->slot);

        return $uiSlot === null ? null : [$this->player->getUIInventory(), $uiSlot];
    }

    /**
     * @return array{Inventory, int}|null
     */
    private function resolveMountSlot(StackRequestSlot $slot) : ?array{
        $window = $this->inventoryManager->getWindow();
        $mount = $window?->getActor();

        if($window?->getType() !== ContainerWindow::TYPE_HORSE || !$mount instanceof Rideable ||
            $slot->dynamicContainerId !== null || !$this->inventoryManager->canUseMountInventory($mount)){
            return null;
        }

        return $window->resolve($slot->containerId, $slot->slot);
    }

    /**
     * @return array{Inventory, int}|null
     */
    private function resolveTradeSlot(StackRequestSlot $slot) : ?array{
        $window = $this->inventoryManager->getWindow();
        if(!$window instanceof TradeWindow || $slot->dynamicContainerId !== null || $this->inventoryManager->isTradeClosing() ||
            !$this->inventoryManager->canUseTrade($window->getActor())){
            return null;
        }

        $expected = match($slot->containerId){
            ContainerIds::TRADE_INPUT_ONE => Player::UI_LEGACY_TRADE_INPUT_ONE,
            ContainerIds::TRADE_INPUT_TWO => Player::UI_LEGACY_TRADE_INPUT_TWO,
            ContainerIds::TRADE_TWO_INPUT_ONE => Player::UI_TRADE_INPUT_ONE,
            ContainerIds::TRADE_TWO_INPUT_TWO => Player::UI_TRADE_INPUT_TWO
        };

        return $slot->slot === $expected ? [$this->player->getUIInventory(), $expected] : null;
    }

    private function isCraftingSlot(int $slot) : bool{
        [$offset, $size] = $this->getCraftingGrid();

        return $slot >= $offset && $slot < $offset + $size * $size;
    }

    private function slot(?StackRequestSlot $slot) : StackRequestSlot{
        if($slot === null){
            throw new UnexpectedValueException("Missing slot");
        }

        if($slot->containerId === ContainerIds::CREATED_OUTPUT){
            return $slot;
        }

        if($slot->containerId === ContainerIds::CARTOGRAPHY_RESULT_PREVIEW && $slot->slot === Player::UI_CREATED_OUTPUT && $this->cartographyResult !== null){
            return new StackRequestSlot(ContainerIds::CREATED_OUTPUT, null, $slot->slot, $slot->stackNetworkId);
        }

        if($this->pendingTrade !== null && $slot->dynamicContainerId === null && $slot->slot === Player::UI_CREATED_OUTPUT &&
            in_array($slot->containerId, [ContainerIds::TRADE_RESULT_PREVIEW, ContainerIds::TRADE_TWO_RESULT_PREVIEW], true)){
            return new StackRequestSlot(ContainerIds::CREATED_OUTPUT, null, $slot->slot, $slot->stackNetworkId);
        }

        [$inventory, $index] = $this->resolve($slot);
        $key = self::key($inventory, $index);
        $named = $slot->stackNetworkId;

        // In one request a slot can be used again by its original ID or by the request ID.
        if($named < 0 && $named === $this->requestId && isset($this->changes[$key])){
            return $slot;
        }

        $expected = $this->changes[$key][3] ?? $this->inventoryManager->getStackId($inventory, $index);

        if($named < 0){
            $named = $this->requestStacks[$named][$key] ?? null;
        }

        if($named !== $expected){
            $this->resync[$key] = [$inventory, $index];
            throw new UnexpectedValueException("Stack ID mismatch in container {$slot->containerId} slot {$slot->slot}: client {$slot->stackNetworkId}, server {$expected}");
        }

        return $slot;
    }

    private function getItem(StackRequestSlot $slot) : Item{
        [$inventory, $index] = $this->resolve($slot);

        return $inventory->getItem($index);
    }

    private function getStackId(StackRequestSlot $slot) : int{
        [$inventory, $index] = $this->resolve($slot);

        return $this->inventoryManager->getStackId($inventory, $index);
    }

    private function setItem(StackRequestSlot $slot, Item $item, ?int $stackId = null) : void{
        [$inventory, $index] = $this->resolve($slot);
        $key = self::key($inventory, $index);

        if(!isset($this->changes[$key])){
            $this->changes[$key] = [$inventory, $index, $inventory->getItem($index), $this->inventoryManager->getStackId($inventory, $index)];
        }

        $inventory->setItem($index, $item);

        if($stackId !== null){
            $this->inventoryManager->setStackId($inventory, $index, $stackId);
        }

        $item = $inventory->getItem($index);
        $stackId = $this->inventoryManager->getStackId($inventory, $index);
        $this->requestStacks[$this->requestId][$key] = $stackId;
        // The same inventory slot can be addressed through different client containers.
        $this->responseSlots[$slot->containerId][$slot->slot] = [$slot->slot, $item->getCount(), $stackId, $item->getCustomName() ?? "", $item->getDamage()];
    }

    private function undo() : void{
        foreach($this->changes as [$inventory, $index, $before, $stackId]){
            $inventory->setItem($index, $before);
            $this->inventoryManager->setStackId($inventory, $index, $stackId);
        }

        unset($this->requestStacks[$this->requestId]);
    }

    private static function key(Inventory $inventory, int $index) : string{
        return spl_object_id($inventory) . ":" . $index;
    }
}