# Items and inventories

[Plugin documentation](README.md)

## Editing item stacks

```php
use raspberry\item\Item;
use raspberry\item\ItemIds;
use raspberry\item\enchantment\Enchantment;

$sword = (new Item(ItemIds::DIAMOND_SWORD))
    ->setCustomName("Arena Sword")
    ->setLore(["Awarded for winning a duel"])
    ->setCount(1)
    ->setEnchantment(Enchantment::SHARPNESS, 3)
    ->setRemainingDurability(500);

$player->getInventory()->setItemInHand($sword);
```

`setEnchantments([Enchantment::SHARPNESS->value => 3, Enchantment::UNBREAKING->value => 2])` replaces the whole enchantment list. Use `setEnchantment()` to update just one level, `removeEnchantment()` to remove one, and `setCustomName(null)` or `setLore([])` to clear the display text.

Use `getMaxStackSize()`, `getMaxDurability()`, and `getRemainingDurability()` to read item limits. `setMeta()` changes the item variant when applicable. `getBlockState(Facing::NORTH)` returns the default placement state for that side, or `null` for an item like a sword. Actual placement applies the orientation and support rules at the target.

Use `appendLore("Second line")` to add text to the existing lore. `withCount($count)` creates a copy with the given count and keeps the original stack intact.

Store data under your plugin name with `setPluginData()`. Each plugin reads its own entry with `getPluginData()` and can remove it by passing `null` to the setter.

```php
use raspberry\nbt\tag\CompoundTag;

$kit = new CompoundTag()->setString("kit", "duels");
$sword->setPluginData("Arena", $kit);
$name = $sword->getPluginData("Arena")?->getString("kit");
```

The getter and setter both copy the compound. The data travels with the stack through item serialization and participates in stack comparisons. Use `$item->toNbt()` and `Item::fromNbt($tag)` to save or restore the whole item. Commit inventory changes with the inventory's setter after editing the item.

For new item identifiers, icons, use callbacks, and cooldowns, see [Custom content](custom-content.md#items-and-blocks).

## Mount equipment

Use `Player::openMountInventory($mount, $inventory)` to show two equipment slots for a nearby, spawned mount with a horse-compatible client actor type. The call takes a rideable entity and a `raspberry\inventory\MountInventory`. The inventory defaults to a saddle slot and a horse armor slot. Pass lists of accepted item IDs to its constructor to change what each slot accepts. An empty list disables new items in that slot. Use `Player::closeMountInventory()` to close the equipment screen.

Listen for `PlayerMountInventoryRequestEvent` when a player presses the inventory key while riding. Use `getMount()` to identify the mount and `setInventory($inventory)` to supply its inventory. Reuse the same inventory for each viewing player. The plugin owns the mount and is responsible for persisting its equipment and applying equipment effects.

## Merchant trading

Use `Player::openTrade($merchant, $offers, $title)` with a nearby villager or wandering trader that the player can see. A plugin can open the screen from `PlayerInteractEntityEvent` and cancel the usual interaction once it opens. Create offers with `new TradeOffer($firstCost, $result, $secondCost, $maxUses)` from `raspberry\inventory`. Pass `null` for a single payment and omit the use limit for unlimited stock.

Reuse the same offer objects to share stock. Read `getUses()` for persistence, pass the saved count to the constructor, or call `restock()` to reset it. Use `Player::refreshTradeOffers()` to send refreshed stock to an open screen and `closeTrade()` to close the screen and return unused items. Trades use the standard cancellable `InventoryTransactionEvent`.

## Armor trim registry

The vanilla pattern and material registry is sent before crafting recipes on join. Use `Server::getTrimData()` to read it. Call `Player::sendTrimData($data)` to replace it for a connected player. A `TrimDataPacket` takes pattern pairs of item identifier and pattern ID, and material triples of material ID, text color and item identifier. Custom entries also need matching client assets and server recipes.

## Player armor

Use `Player::setArmorVisible(false)` to hide equipped armor from other players. This is a session setting and the armor still protects its wearer. Read it with `isArmorVisible()` and listen for `PlayerArmorVisibilityChangeEvent` to cancel client requests to change it.

Use `Player::wearArmor(ArmorInventory::SLOT_CHEST, $amount)` to apply durability wear to equipped armor. It uses the same Unbreaking and item break behavior as combat. The method returns whether the slot changed.

## Virtual containers

```php
use raspberry\inventory\Inventory;

$inventory = new Inventory(27);
$player->openVirtualContainer($inventory, "Shared supplies");
```

Give the inventory 1 to 54 slots and a title of up to 256 bytes. Keep the `Inventory` object in your plugin to use it again, or open the same object for multiple players to share its contents. Set slots with `Inventory::setItem()`. Player item moves raise `InventoryTransactionEvent` and roll back when cancelled.

`openVirtualContainer()` returns whether the screen request was sent. A busy client can decline the request. `getVirtualContainer()` returns the player's active inventory or `null`. `closeVirtualContainer()` requests closure and returns whether it started. Listen for `InventoryCloseEvent` before opening a replacement screen. `getVirtualCause()` gives the virtual close cause, or `null` for a regular container. The inventory is available as `$event->getWindow()->inventory` when the window is a `VirtualContainerWindow`.

## Cursor item drags

`Player::isDraggingCursorItem()` reports whether the client is splitting its cursor stack across inventory slots. Listen for `raspberry\event\inventory\InventoryCursorDragEvent` to observe the start or end through `isDragging()`. To inspect or cancel the actual item moves, use `InventoryTransactionEvent`.

## Inventory preferences

`Player::getInventoryOptions()` returns the saved inventory and crafting tabs, layouts and recipe filter. Pass a `raspberry\inventory\InventoryOptions` to `Player::setInventoryOptions()` to change those preferences and sync them to the client.

Use `Player::getFurnaceOptions(FurnaceOptions::SMOKER)` and `Player::setFurnaceOptions($type, $options)` to read and change furnace recipe book preferences. The furnace, blast furnace and smoker each have their own settings. Both getters return `null` until that player has preferences for the selected UI. Preferences are stored with player data and sent when the player joins.

## Books and item picking

```php
use raspberry\item\Book;

$book = Book::createWritten("Welcome", "Server", ["Visit /spawn to get started."]);
$player->getInventory()->addItem($book);
```

Use `Book::createWritable()` for a book and quill and `Book::getPages()` to read either kind. Use `Book::copy($book, $count)` to create copies of a signed book and `Book::getGeneration($book)` to read its generation. A copy of a copy cannot be copied again. Listen for `raspberry\event\player\PlayerEditBookEvent` to cancel an edit or replace its result.

`Player::pickBlock($x, $y, $z)` selects a matching inventory item or creates it in Creative. `Player::pickActor($actorId)` picks a supported mob's spawn egg in Creative. Both methods return whether the pick succeeded.

In the crafting grid, signed books can be copied with blank books and quills. A patterned banner and a blank banner of the same base color yield two matching banners. For these recipes, `CraftItemEvent::getOutputs()` includes the copied data.

Firework stars, fade colors, and rockets share the `minecraft:fireworks` recipe ID. `CraftItemEvent::getOutputs()` includes the crafted item with its colors and effects. The plain Flight 1–3 rocket recipes also have their own IDs.

For an open stonecutter, `Player::getStonecutterRecipeIndex()` reads the selected recipe's zero-based UI index. It returns `-1` when there is no selection and `null` when the stonecutter is closed. `Player::setStonecutterRecipeIndex($index)` updates the selection for that player and accepts `-1` to clear it. It returns `false` if the screen is closed or that index is unavailable for the input.
