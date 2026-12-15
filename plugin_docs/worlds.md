# Server and worlds

[Plugin documentation](README.md)

## Server, player, and world APIs

| Task | API |
| --- | --- |
| Find players or run commands | `Server::getOnlinePlayers()`, `getPlayerByPrefix()`, `dispatchCommand()` |
| Read tick performance | `Server::getTicksPerSecond()`, `getTickTime()` in milliseconds, and `getTickUsage()` as a percentage of the 50 ms tick budget. Each has an `Average` variant over the last 100 completed ticks. |
| Change the advertised message | `Server::setMotd()` updates the running server. `server-name` sets the startup default. |
| Change difficulty or default game mode | `Server::setDifficulty()` and `setDefaultGameMode()` save the setting and synchronize it to clients. |
| Find a loaded world | `Server::getWorldManager()->getWorldByName($name)` looks up the folder name and returns `null` if it is unloaded. `getDefaultWorld()` returns the default world. |
| Access dimensions | `World::getOverworld()`, `getNether()`, `getEnd()`, and `getDimensionWorld()` work from any dimension. RaspberryX loads or creates the Nether and End on demand. |
| Get the world folder name | `World::getFolderName()` and `getName()` both return the name of the folder directly under `worlds/`, including when called from the Nether or End. |
| Identify a player | `Player::getUniqueId()` returns a Ramsey `UuidInterface` with `toString()` and `getBytes()`. `getXuid()` returns the Xbox ID. |
| Check a session or play history | `isConnected()`, `isOnline()`, `getFirstPlayed()`, `getLastPlayed()`, `hasPlayedBefore()` |
| Access inventories | `getInventory()`, `getArmorInventory()`, `getOffHandInventory()` |
| Teleport or transfer a player | `Player::teleport($position)` accepts a `raspberry\world\Position` to include the destination world. Use `transfer($address, $port)` for a different server. |
| Work with packets | `DataPacketReceiveEvent`, `DataPacketSendEvent`, and `getNetworkSession()->sendDataPacket()` |
| Show scoreboard objectives | `Player::getScoreboard()` manages the sidebar, player list and below-name display slots for that viewer. |
| Show a boss bar | `Player::getBossBar()` manages a title, progress, color and overlay for that viewer. |
| Apply a stage of anvil wear | `raspberry\crafting\Anvil::damageBlock($world, $x, $y, $z)` returns the new block state, or `null` when no anvil could be changed. |

## Placed blocks

`World::getBlockAt($x, $y, $z)` returns a live `raspberry\block\Block` at integer coordinates. Use `getPosition()`, `getWorld()`, or `getSide(Facing::NORTH)` to work with its location and neighbors. `getState()` returns the current primary state, `getSecondaryState()` reads the waterlogging layer, and `getBlockEntity()` accesses data such as a chest's inventory.

```php
use raspberry\block\BlockIds;
use raspberry\block\BlockProperties;
use raspberry\math\Facing;

$block = $world->getBlockAt($x, $y, $z);
$block->setType(BlockIds::OAK_LOG)
    ->setProperty(BlockProperties::PILLAR_AXIS, "x");
$above = $block->getSide(Facing::UP)->getState();
```

Use `setState($state)` to apply several properties in a single edit. Build a validated state with `Server::getBlockStateRegistry()->get($id, $properties)`. A live block edit uses world updates and creates a default block entity where required. For structures with several parts, supply each part's state or let the player placement path build the parts.

## Player block placement

Register `BlockPlacementEvent` to read the item, clicked block, original face, and hit position relative to the clicked block. Use `setFace(Facing::UP)` to change which side RaspberryX plans against. The block's usual support and orientation rules still apply.

Register `BlockPlaceEvent` to read the chosen position and effective face. `getTargetBlock()` reads the block currently at that position. `getBlock()` returns the proposed new state. Call `setBlock($state)` to replace it or `setBlockProperty($property, $value)` to change an individual property. RaspberryX validates the resulting state and checks support and collision before commit. It builds paired parts such as a bed's head from the updated state. Cancel either event to keep the held item and resync the client.

## Mining and pick block

Use `$block->getBreakInfo()` to inspect the block's hardness or check `canHarvest($tool)`. `$block->getDrops($tool)` previews the drops, including configured custom drops and item data such as a shulker box's contents. Container items that spill separately are handled during the actual break.

Use `$block->getPickItem()` to get the same item that the player pick-block action selects, or `null` if the block has no pick item. Pass `true` to include optional block data such as banner patterns or the contents of a shulker box.

Listen for `BlockBreakEvent` to read the live target through `getTargetBlock()`, the tool snapshot through `getTool()`, and the mining face through `getFace()`. Change survival drops with `setDrops($items)`. Use `getXp()` and `setXp($amount)` to read or replace the XP award. Pass `0` to suppress it or `null` to restore the default award for that block. Cancelling the event stops the break and its rewards. [Custom block drops and XP](custom-content.md#block-drops-and-xp)

## GameTests

Use `Server::getGameTests()->register($plugin, $name, $test)` to register a test that an operator can request from a GameTest client. The callback receives the requesting `Player`, a `GameTestRequestPacket`, and the repetition number starting at 1. Return `null` for success or a string that describes the failure. Read the origin, rotation and row settings from the request when laying out the test.

The origin must be in a loaded chunk. RaspberryX runs up to 128 repetitions, with at most eight per server tick and one by default. If the client requests stop on failure, the first failure ends the run. Otherwise RaspberryX finishes the repetitions and reports the first failure. Use `unregister($plugin, $name)` to remove a test from future requests.

Use `Player::sendGameTestResult($name, $error)` when a plugin supplies the reply. Pass `null` for success.

## Structure templates

Use `Server::getStructureTemplates()` to register templates for creative operators to query and export from Load mode. Construct a `StructureTemplate` from a compound tag or call `StructureTemplate::fromFileData($bytes)` with the bytes of a `.mcstructure` file. Both classes are in `raspberry\world\structure`.

Call `$templates->register($name, $template)` with the exact name used in the structure block. Use `get($name)` or `unregister($name)` to look up or remove an entry. Registered names are looked up in memory.

Plugins handling `StructureTemplateDataRequestPacket` through `DataPacketReceiveEvent` can cancel the default reply and use `Player::sendStructureTemplate($name, $type, $template)`. For an unavailable template, pass `null`. A plugin can use this path to provide its own export from Save mode.

## Structure block editor

Creative operators can edit nearby structure blocks. RaspberryX saves the editor mode, name, offsets, dimensions, rotation, mirror, and other Bedrock block entity settings with the chunk. Use `StructureBlock::getEditorData()` to read the settings and `setEditorData($world, $data, $keepStructureVoid, $editorId)` to apply changes and refresh the block for viewers.

Listen for `PlayerStructureBlockUpdateEvent` to inspect or cancel an edit. `getPosition()` identifies the block and `getRequest()` exposes the settings and `shouldTrigger` flag. Plugins can use the flag to run Save or Load actions.

Listen for `PlayerStructureTemplateRequestEvent` to supply a template with `setTemplate($template)` for a query or export, including an export from Save mode. Use `getRequest()` to read the name, position, settings, and operation. Pass `null` to reply that the template is unavailable.

## Command block editor

Creative operators can edit nearby impulse, repeating, and chain command blocks. The settings are saved with the chunk. Use `CommandBlock::getSettings($world)` to read them and `setSettings($world, $settings)` to update the block and sync viewers. `CommandBlockSettings` and `CommandBlockMode` are in `raspberry\block\entity`.

Listen for `PlayerCommandBlockUpdateEvent` to inspect, replace, or cancel a proposed edit. Use `getPosition()` for the block and `getSettings()` or `setSettings($settings)` for the proposed settings. Command execution and command block minecart editing are pending.

## Environment attribute layers

Call `Player::sendEnvironmentAttributeLayers($layer)` with an `EnvironmentAttributeLayer` for a dimension. Use `setEnvironmentAttributeLayerSettings($name, $dimension, $settings)` to change its priority, blend weight, enabled state or transition pause state. Use `setEnvironmentAttributes($name, $dimension, $attribute)` or `removeEnvironmentAttributes($name, $dimension, $attributeName)` to change its contents.

Use an `EnvironmentAttributeValue` for a boolean, float, list of four RGBA channels or string. An `EnvironmentAttribute` can also take an `EnvironmentAttributeTransition` with a starting value, duration in ticks and world clock name. These types are in `raspberry\network\mcpe\protocol\types`. Choose attribute and noise names known to the client's content. Layers affect the recipient's client and can be sent again on reconnect.

## World clocks

RaspberryX registers the Overworld clock and its standard time markers when the player joins. The clock follows world time and the daylight-cycle rule. Use `World::getWorldClockState()` to read the current state.

Use `Player::sendWorldClockRegistry($clock)` to send the base clock together with plugin clocks for that player. Pass a `WorldClock` with a `WorldClockState` and optional `WorldClockMarker` entries. These types are in `raspberry\network\mcpe\protocol\types`. Use `WorldClock::idForName($name)` to derive the Bedrock ID for a clock or marker.

After sending the registry, use `syncWorldClockStates($state)`, `addWorldClockMarkers($clockId, $marker)`, or `removeWorldClockMarkers($clockId, $markerId)` to send changes. Clock times and marker periods are in ticks. Use `World::setTime()` or the daylight-cycle rule for server-wide time changes within the world.

## Block updates

Use `Player::sendBlockChanges([[$x, $y, $z, $state], ...])` to send temporary block visuals to one player. Each entry uses a `BlockState`. Pass `layer: 1` for the secondary liquid layer. Send the current world block states to restore the view.

Use `World::setBlockWithActorTransition()` for a real block change linked to a moving actor. Pass `BlockActorTransition::BLOCK_TO_ACTOR` to show the actor as the block changes, or `ACTOR_TO_BLOCK` before closing an actor that becomes a block. The enum is in `raspberry\network\mcpe\protocol\types\block`.

## Maps

Use `Server::getInstance()->getMapManager()` to create and look up persistent maps.

```php
$maps = Server::getInstance()->getMapManager();
$position = $player->getPosition();
$map = $maps->createMap($player->getWorld(), $position->getFloorX(), $position->getFloorZ());
$player->getInventory()->addItem($map->getItem(locator: true));
```

A map keeps the same ID through inventory moves and server restarts. Use `MapData::getIdFromItem()` to read the ID from a filled map, then `$maps->getMap($id)` to open its data. `$map->getItem()` creates another item that shares the original map.

For a custom image, pass `locked: true` and `pixels: $pixels` to `createMap()`. The texture is 128 by 128 pixels, in row order from the top left, with four bytes per pixel in BGRA order. `$map->setPixels($pixels)` changes the texture and `$maps->sendMap($player, $map)` sends it immediately.
