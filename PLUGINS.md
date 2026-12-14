# Plugins:
RaspberryX plugins are written in PHP and packed into a .phar file. If you made PocketMine-MP plugins before some things will look familiar, but the API is different so PocketMine plugins will NOT work here.

This is still **ALPHA** so the API can change between versions.

# Getting started:
A plugin is a folder that looks like this:
```
HelloWorld/
 - plugin.yml
 - src/
    - Main.php
    - command/HealCommand.php
 - resources/
    - config.yml
```

`src/` has your classes and `resources/` has files you want to ship with the plugin (config, lang files ect). `resources/` is optional.

# plugin.yml:
This tells the server what your plugin is.
```yml
name: HelloWorld
main: hello\Main
version: 1.0.0
api: 1.0.0-alpha1
src-namespace-prefix: hello
description: Says hi to players
author: you

commands:
  hello:
    description: Says hello back
    usage: /hello [name]
    permission: helloworld.command.hello

permissions:
  helloworld.command.hello:
    description: Lets you use /hello
    default: true
  helloworld.command.heal:
    description: Lets you use /heal
    default: op
```

| Key | What it does |
| --- | --- |
| `name` | Your plugin's name, letters, digits, spaces, `_`, `.` and `-` only |
| `main` | Your main class with its namespace, it can't be in the `raspberry` namespace |
| `version` | Your plugin's version |
| `api` | The server API versions your plugin is made for, it loads when the major version is the same and the server isn't older |
| `src-namespace-prefix` | The namespace of the classes right in `src/`, leave it out if `src/` has the namespace folders in it |
| `description`, `author`, `authors`, `website` | Info about your plugin |
| `depend` | Plugins that have to be there and enabled first |
| `softdepend` | Plugins that get enabled first if they are there |
| `loadbefore` | Plugins your plugin gets enabled before |
| `load` | `POSTWORLD` (default) or `STARTUP` if you need to be enabled before the world loads |
| `commands` | Commands with their description, usage, permission and aliases |
| `permissions` | Permission definitions. Defaults are `true`, `false`, `op`, `notop`, and `console`. Use `children` to declare grants or denials tied to a parent permission. |

# The main class:
Your main class extends `PluginBase`. The loader constructs your plugin and runs its lifecycle hooks. Add `join-message: "Welcome to the server!"` to `resources/config.yml` for this example.
```php
<?php

declare(strict_types=1);

namespace hello;

use raspberry\plugin\PluginBase;
use raspberry\plugin\PluginCommand;

use raspberry\command\CommandSender;

use raspberry\event\Listener;
use raspberry\event\Priority;
use raspberry\event\EventPriority;
use raspberry\event\block\BlockBreakEvent;
use raspberry\event\player\PlayerJoinEvent;

use raspberry\scheduler\ClosureTask;

use hello\command\HealCommand;

class Main extends PluginBase implements Listener{

    protected function onEnable() : void{
        $this->saveDefaultConfig();
        $this->getServer()->getPluginManager()->registerEvents($this, $this);
        $this->registerCommand("heal", new HealCommand($this));

        $this->getScheduler()->scheduleRepeatingTask(new ClosureTask(function() : void{
            $this->getServer()->broadcastMessage("Remember to drink water");
        }), 20 * 60 * 5);

        $this->getLogger()->info("HelloWorld is on");
    }

    public function onJoin(PlayerJoinEvent $event) : void{
        $event->getPlayer()->sendMessage($this->getConfig()->getString("join-message"));
    }

    #[Priority(EventPriority::HIGH)]
    public function onBreak(BlockBreakEvent $event) : void{
        if($event->getBlock()->getName() === "minecraft:bedrock"){
            $event->cancel();
        }
    }

    public function onCommand(CommandSender $sender, PluginCommand $command, array $args) : bool{
        if($command->getName() === "hello"){
            $sender->sendMessage("Hello " . ($args[0] ?? $sender->getName()) . "!");
            return true;
        }

        return false;
    }
}
```

- `onLoad()` runs when your plugin is loaded, before any plugin is enabled
- `onEnable()` runs after the data folder is created. Register listeners and commands and schedule tasks here.
- `onDisable()` runs when the server stops or your plugin gets disabled. The server removes your tasks, listeners, commands, and permission attachments afterward.

`Main::getInstance()` returns the plugin instance from `onLoad()` onward. On an ordinary class, `SingletonTrait` constructs the instance on first access when there are no required constructor arguments. If arguments are required, the class must register its instance with the protected `setInstance()` method.

# Events:
Make a class implement `Listener` and register it with `registerEvents()`. Every public method that takes one event is a handler, the name of the method doesn't matter.

- `#[Priority(EventPriority::HIGH)]` changes when your handler runs. It goes `LOWEST`, `LOW`, `NORMAL` (default), `HIGH`, `HIGHEST` then `MONITOR`. Only look at the event in `MONITOR`, don't change it
- `#[HandleCancelled]` makes your handler get events another plugin already cancelled
- Events that can be cancelled have `cancel()`, `uncancel()` and `isCancelled()`

You can also register one handler with a closure:
```php
$this->getServer()->getPluginManager()->registerEvent(PlayerJoinEvent::class, function(PlayerJoinEvent $event) : void{
    $event->setJoinMessage(null);
}, $this);
```

`EntityShootBowEvent` runs for each arrow or rocket from bows and crossbows, including skeleton shots. Use `getBow()` to read the weapon, `getProjectile()` to customize the shot, or `setForce()` to scale its initial velocity. A cancelled shot leaves the weapon and ammunition alone. Cancelling any shot in Multishot cancels the whole volley.

`ProjectileLaunchEvent` runs before registration in the world. It covers bow and crossbow shots, thrown potions, snowballs, eggs, ender pearls, XP bottles, tridents, and dispenser projectiles. Use `getEntity()` to change the projectile's initial motion. `getShooter()` and `getDispenser()` identify the source when present. A bow or crossbow shot reaches this event after `EntityShootBowEvent` approves it.

### Every event right now
`PlayerTransferEvent` lets plugins cancel or change the transfer address, port, or message.

- **block**: BlockBreakEvent, BlockBurnEvent, BlockChangeEvent, BlockDetachEvent, BlockFadeEvent, BlockFallEvent, BlockFormEvent, BlockGrowEvent, BlockIgniteEvent, BlockPlaceEvent, BlockSpreadEvent, LeavesDecayEvent, SignChangeEvent, StructureGrowEvent
- **entity**: EntityBlockChangeEvent, EntityCombustEvent, EntityDamageEvent, EntityDeathEvent, EntityDespawnEvent, EntityEffectAddEvent, EntityEffectRemoveEvent, EntityRegainHealthEvent, EntityShootBowEvent, EntitySpawnEvent, EntityTeleportEvent, EntityTrampleFarmlandEvent, ExplosionPrimeEvent, ItemSpawnEvent, ProjectileLaunchEvent
- **inventory**: CraftItemEvent, FurnaceBurnEvent, FurnaceSmeltEvent, InventoryCloseEvent, InventoryOpenEvent, InventoryTransactionEvent
- **player**: PlayerBedEnterEvent, PlayerBedLeaveEvent, PlayerBucketEmptyEvent, PlayerBucketFillEvent, PlayerChatEvent, PlayerClientOptionsChangeEvent, PlayerCommandEvent, PlayerCreditsFinishedEvent, PlayerDeathEvent, PlayerDropItemEvent, PlayerEmoteEvent, PlayerExhaustEvent, PlayerExperienceChangeEvent, PlayerGameModeChangeEvent, PlayerInteractEntityEvent, PlayerInteractEvent, PlayerItemConsumeEvent, PlayerItemHeldEvent, PlayerItemUseEvent, PlayerJoinEvent, PlayerJumpEvent, PlayerKickEvent, PlayerLoginEvent, PlayerMoveEvent, PlayerPickupItemEvent, PlayerPreLoginEvent, PlayerQuitEvent, PlayerRespawnEvent, PlayerToggleFlightEvent, PlayerToggleGlideEvent, PlayerToggleSneakEvent, PlayerToggleSprintEvent, PlayerToggleSwimEvent
- **plugin**: PluginEnableEvent, PluginDisableEvent
- **server**: DataPacketReceiveEvent, DataPacketSendEvent, ServerCommandEvent
- **world**: ChunkLoadEvent, ChunkUnloadEvent, ExplosionEvent, LightningStrikeEvent, SpawnChangeEvent, WeatherChangeEvent, WorldLoadEvent, WorldSaveEvent, WorldUnloadEvent

They're all in `raspberry\event\<folder>`, like `raspberry\event\player\PlayerJoinEvent`.

# Commands:
There's two ways to make a command.

**1. In plugin.yml**: put it under `commands:` and handle it in `onCommand()` in your main class like `/hello` above. `$args` is the words typed after the command. Return `false` and the player gets a syntax error like vanilla.

**2. Your own command class (preferred method)**: extend `PluginOwnedCommand` and register it with `registerCommand()`. This way you get real Bedrock command arguments, so players get autocomplete and the client checks the types for you.
```php
<?php

declare(strict_types=1);

namespace hello\command;

use raspberry\command\CommandSender;
use raspberry\command\ParameterBuilder;

use raspberry\command\argument\IntArgument;
use raspberry\command\argument\TargetArgument;

use raspberry\plugin\PluginOwnedCommand;

use raspberry\player\Player;

class HealCommand extends PluginOwnedCommand{

    protected function configure() : void{
        $this->setName("heal");
        $this->setDescription("Heals players");
        $this->setPermission("helloworld.command.heal");
        $this->setAliases(["h"]);

        $builder = new ParameterBuilder(0);
        $builder->addArgument(0, new TargetArgument("player", true));
        $builder->addArgument(1, new IntArgument("amount", true));
        $this->addParameterBuilder($builder);
    }

    public function onSent(CommandSender $sender, string $label, array $args) : void{
        /** @var list<Player> $players */
        $players = $this->targetsOrSelf($sender, $args, "player");

        foreach($players as $player){
            $player->setHealth($player->getHealth() + ($args["amount"] ?? $player->getMaxHealth()));
            $this->success("Healed " . $player->getName());
        }
    }
}
```

- Everything goes in `configure()`: the name, description, permission, aliases and what it takes. No constructor, register it with `new HealCommand($this)`
- `onSent()` runs it with what each argument read, by name
- A `ParameterBuilder` is one way to type the command, the number you give it is its place in the list (0 first). Add as many as you need with `addParameterBuilder()`
- `addArgument(position, argument)` puts an argument at a spot. Give one spot more than one argument and the player can type either one, like `/gamemode` takes a name or a number at 0
- A builder can have its own permission with `setPermission()`, players without it don't see that way to type it
- Pass `true` after the name to make it optional, nothing required can come after an optional one
- A target gives you a list of players, so `@a` and `@p` work. `targetsOrSelf()` gives you the sender when it was left out
- Send results with `$this->success()` and `$this->failure()`. Plain text, or a `new Translation("commands.give.success", [...])` so the player sees it in their language. They go back to the player as the command's output like vanilla, failures in red
- Throw a `CommandException` to stop and show a failure, like `throw new CommandException("commands.generic.noTargetMatch")`
- Not for the console? Check `$sender instanceof Player` in `onSent()` and throw
- If another plugin already has the name, yours becomes `/yourplugin:heal`

### Arguments:
| Argument | Typed like | You get |
|---|---|---|
| `IntArgument` | `64` | int |
| `FloatArgument` | `1.5` | float |
| `RelativeValueArgument` | `90`, `~`, `~-15` | `RelativeValue`, use `->from($origin)` |
| `WildcardIntArgument` | `5` or `*` | int, or null for `*` |
| `BoolArgument` | `true` | bool |
| `StringArgument` | `word` or `"two words"` | string |
| `TargetArgument` | `Steve`, `@a[r=10]` | list of players, or the text with `resolve: false` |
| `WildcardTargetArgument` | same, or `*` for everyone | list of players |
| `PositionArgument` | `10 64 ~2`, `^ ^ ^5` | Vector3 |
| `BlockPositionArgument` | `10 64 -3` | Vector3 of the block |
| `MessageArgument` | rest of the line, `@a` becomes names | string |
| `RawTextArgument` | rest of the line as typed | string |
| `CommandLineArgument` | another command, like after `/execute run` | string |
| `JsonArgument` | `{"rawtext":[]}` | array |
| `BlockStatesArgument` | `["open_bit"=true]` | array |
| `IntegerRangeArgument` | `5`, `1..5`, `..5` | `["min" => ?int, "max" => ?int]` |
| `OperatorArgument` | `+=` | string |
| `CompareOperatorArgument` | `>=` | string |
| `EquipmentSlotArgument` | `slot.weapon.mainhand` | string |
| `FilePathArgument` | `folder/name` | string |
| `PostfixArgument` | `5L` | int |
| `EnumArgument` | one of a `CommandEnum`'s values | string |
| `KeywordArgument` | one fixed word, like `facing` | string |
| `ItemArgument` | `diamond` | the item id |
| `EffectArgument` | `speed` | Effect |
| `EnchantmentArgument` | `sharpness` | Enchantment |
| `EntityTypeArgument` | `zombie` | the entity id |
| `GameModeArgument` | `creative`, `c` | GameMode |
| `CommandNameArgument` | a command's name | string |

Make your own by extending `Argument`: `accepts()` says if the text is the right kind and `read()` turns it into what you get.

### More ways to type it:
Every way to type the command is its own `ParameterBuilder`. A fixed word like `set` is just a `KeywordArgument`:
```php
protected function configure() : void{
    $this->setName("warp");

    $set = new ParameterBuilder(0);
    $set->setPermission("helloworld.command.warp.set");
    $set->addArgument(0, new KeywordArgument("action", "WarpSet", ["set", "make"]));
    $set->addArgument(1, new StringArgument("name"));
    $this->addParameterBuilder($set);

    $go = new ParameterBuilder(1);
    $go->addArgument(0, new StringArgument("name"));
    $this->addParameterBuilder($go);
}

public function onSent(CommandSender $sender, string $label, array $args) : void{
    if(isset($args["action"])){
        $this->success("Set warp " . $args["name"]);
    }else{
        $this->success("Warped to " . $args["name"]);
    }
}
```
- `/warp set home` and `/warp make home` use the first one, `/warp home` the second
- They're tried in order, the first one that fits wins
- The 2nd thing in `KeywordArgument` is how it looks in the client, `/time add` is `<mode: TimeModeAdd>`

# Permissions

Check permissions with `hasPermission()`. Under `permissions` in the manifest, `true` grants everyone access, `false` requires an explicit grant, `op` includes the console, `notop` applies to non-operator players, and `console` is for the console. A typed command overload can have its own permission.

Create an attachment when granting or denying a permission for the session. The server refreshes the player's command suggestions when permissions change.

```php
$attachment = $player->addAttachment($this);
$attachment->setPermission("helloworld.command.heal", true);

// Call this when the grant expires.
$attachment->remove();
```

# Scheduler:
Tasks run on the server's ticks, 20 ticks is 1 second.
```php
$scheduler = $this->getScheduler();

$scheduler->scheduleTask($task);                          //next tick
$scheduler->scheduleDelayedTask($task, 20 * 5);           //in 5 seconds
$scheduler->scheduleRepeatingTask($task, 20);             //every second
$scheduler->scheduleDelayedRepeatingTask($task, 100, 20); //every second after 5 seconds
```
Use `new ClosureTask(fn() => ...)` for small stuff, or extend `Task` and put your code in `onRun()`. Every schedule gives you a `TaskHandler`, call `cancel()` on it to stop the task. `onCancel()` runs when it's cancelled, also when your plugin gets disabled.

# Config and files:
- `getConfig()` gives you `config.yml` from your data folder. The first time it gets copied from `resources/config.yml`
- Config has `get()`, `getString()`, `getInt()`, `getBool()`, `getArray()`, `set()`, `remove()` and `save()`
- `saveDefaultConfig()` copies bundled `config.yml` when the data folder has no config yet. Use `saveConfig()` to save edits.
- `saveResource("lang/en.yml")` copies one bundled resource. Pass `true` as the second argument to replace an existing copy. `getResource()` and `getResources()` expose bundled paths.
- `getDataFolder()` returns `plugin_data/<YourPlugin>/` with a trailing slash. For a database, use `$this->getDataFolder() . "database/database.db"` after creating its parent directory.
- `reloadConfig()` reads the config again if someone changed it while the server is running

# Server, player, and world APIs

| Task | API |
| --- | --- |
| Find players or run commands | `Server::getOnlinePlayers()`, `getPlayerByPrefix()`, `dispatchCommand()` |
| Read tick performance | `Server::getTicksPerSecond()`, `getTickTime()` in milliseconds, and `getTickUsage()` as a percentage of the 50 ms tick budget. Each has an `Average` variant over the last 100 completed ticks. |
| Change the advertised message | `Server::setMotd()` updates the running server. `server-name` sets the startup default. |
| Change difficulty or default game mode | `Server::setDifficulty()` and `setDefaultGameMode()` save the setting and synchronize it to clients. |
| Find worlds and dimensions | `Server::getWorldManager()`, then `getDefaultWorld()`, `getWorld()`, or `getDimensionWorld()` |
| Identify a player | `Player::getUniqueId()` returns a Ramsey `UuidInterface` with `toString()` and `getBytes()`. `getXuid()` returns the Xbox ID. |
| Check a session or play history | `isConnected()`, `isOnline()`, `getFirstPlayed()`, `getLastPlayed()`, `hasPlayedBefore()` |
| Access inventories | `getInventory()`, `getArmorInventory()`, `getOffHandInventory()` |
| Teleport or transfer a player | `Player::teleport($position)` accepts a `raspberry\world\Position` to include the destination world. Use `transfer($address, $port)` for a different server. |
| Work with packets | `DataPacketReceiveEvent`, `DataPacketSendEvent`, and `getNetworkSession()->sendDataPacket()` |
| Show scoreboard objectives | `Player::getScoreboard()` manages the sidebar, player list and below-name display slots for that viewer. |
| Show a boss bar | `Player::getBossBar()` manages a title, progress, color and overlay for that viewer. |
| Apply a stage of anvil wear | `raspberry\crafting\Anvil::damageBlock($world, $x, $y, $z)` returns the new block state, or `null` when no anvil could be changed. |

## Scoreboard and boss bar

```php
use raspberry\player\BossBar;
use raspberry\player\Scoreboard;

$scoreboard = $player->getScoreboard();
$scoreboard->setDisplay(Scoreboard::SIDEBAR, "arena", "Arena");
$scoreboard->setScore("arena", "Kills", 3);
$scoreboard->setScore("arena", "Wins", 1);

// Pass a Player instead of a label for a player score.
$scoreboard->setDisplay(Scoreboard::BELOW_NAME, "health", "HP");
$scoreboard->setScore("health", $player, 20);

$bossBar = $player->getBossBar();
$bossBar->show("Round timer", 1.0, BossBar::GREEN);
$bossBar->setProgress(0.5);
```

Scores and the plugin boss bar belong to the viewer's current session. Call `removeScore()` to delete an entry, `clearDisplay()` to clear a slot while keeping its scores, or `removeObjective()` to delete the objective. Call `hide()` to remove the boss bar. Use progress values from 0.0 to 1.0.

## Resource packs

Register a local `.mcpack` or `.zip` with a root `manifest.json` and resource modules. Packs are offered to new connections in registration order.

```php
$this->saveResource("example.mcpack");
$packs = $this->getServer()->getResourcePacks();
$pack = $packs->addPack($this->getDataFolder() . "example.mcpack");
```

Call `setRequired(true)` to require acceptance of the registered packs. Call `removePack($pack->id)` to remove one from future connections. Increment the manifest version when publishing updated pack contents so the client can download the update.

`Player::hasReportedResourcePacksReady()` reports whether the client sent the optional ready-for-validation notification during this connection. It reports client status only. Packs are still negotiated through the normal download and stack responses.

`Player::getAppliedResourcePacks()` returns the packs in that session's completed stack, keyed by UUID. Listen for `PlayerResourcePackSettingChangeEvent` to receive in-game changes for those packs. Use `getPack()`, `getSettingName()`, and `getValue()` to read the client-reported selection.

## Player skins

Use `Player::setSkin($skin)` with a `raspberry\entity\Skin` to update a player's appearance for clients in the player list. Listen for `PlayerSkinChangeEvent` to inspect, replace, or cancel changes made through the client's skin picker. A relayed picker update is marked untrusted so the receiving client's trusted-skin preference applies.

## Player connection status

`Player::sendTickingAreasLoadStatus(true)` tells the client that your plugin is waiting for a ticking-area preload. Send `false` when it finishes. Your plugin controls the preload operation.

`Player::getNetworkLatency()` gives the latest measured Bedrock packet round-trip time in milliseconds. It returns `null` until a client replies or when a probe goes unanswered. The server sends the current health snapshot on spawn and respawn. Plugins can resend it with `$player->getNetworkSession()->sendHealth()`.

Call `Player::sendServerStats()` to send the latest tick processing time and packet round-trip time in milliseconds. It returns `false` while a latency measurement is unavailable.

## Client chunk cache

Use `Player::supportsClientChunkCache()` to check whether the client advertised blob caching during login. `Player::isClientChunkCacheEnabled()` also checks the native encoder and the session setting. Use `Player::setClientChunkCacheEnabled(false)` to send full chunks for subsequent requests or pass `true` to enable caching again. Existing blob requests can finish after the setting changes.

Caching is enabled by default when both sides support it. Build the updated native library with `composer make-native` to enable the cached encoder. Older native libraries continue to send full chunks.

## On-demand subchunks

Call `Player::setSubChunkRequestsEnabled(true)` to advertise new chunks as biome columns and send block sections when the client requests them. `Player::isSubChunkRequestsEnabled()` reports whether the setting and native encoder are available. Pass `false` to send full columns for future chunks. Previously advertised columns can still be requested until they leave the player's view.

Full column delivery is the default. The on-demand mode uses the updated native library from `composer make-native` and sends section payloads directly. Full column delivery can use the client blob cache.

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

## Mount equipment

Use `Player::openMountInventory($mount, $inventory)` to show two equipment slots for a nearby, spawned mount with a horse-compatible client actor type. The call takes a rideable entity and a `raspberry\inventory\MountInventory`. The inventory defaults to a saddle slot and a horse armor slot. Pass lists of accepted item IDs to its constructor to change what each slot accepts. An empty list disables new items in that slot. Use `Player::closeMountInventory()` to close the equipment screen.

Listen for `PlayerMountInventoryRequestEvent` when a player presses the inventory key while riding. Use `getMount()` to identify the mount and `setInventory($inventory)` to supply its inventory. Reuse the same inventory for each viewing player. The plugin owns the mount and is responsible for persisting its equipment and applying equipment effects.

## Merchant trading

Use `Player::openTrade($merchant, $offers, $title)` with a nearby villager or wandering trader that the player can see. A plugin can open the screen from `PlayerInteractEntityEvent` and cancel the usual interaction once it opens. Create offers with `new TradeOffer($firstCost, $result, $secondCost, $maxUses)` from `raspberry\inventory`. Pass `null` for a single payment and omit the use limit for unlimited stock.

Reuse the same offer objects to share stock. Read `getUses()` for persistence, pass the saved count to the constructor, or call `restock()` to reset it. Use `Player::refreshTradeOffers()` to send refreshed stock to an open screen and `closeTrade()` to close the screen and return unused items. Trades use the standard cancellable `InventoryTransactionEvent`.

## Actor identifiers and XP visuals

Use `Server::getActorIdentifierRegistry()` to look up actor identifiers by name with `get($id)` or list them with `getAll()`. Plugins with matching resource packs can call `register(new ActorIdentifier($id, $runtimeId, $baseId))` before players join. Each identifier and type runtime ID must be unique. The registry is sent at join and describes actor types the client can recognize. The vanilla entries come from the BDS 1.26.70.3 join packet.

Call `Player::sendExperienceOrbVisual($position, $amount)` to send an orb visual to one player. The amount controls the orb size. For collectable XP, use `ExperienceOrb::award($world, $position, $amount)`.

## Armor trim registry

The vanilla pattern and material registry is sent before crafting recipes on join. Use `Server::getTrimData()` to read it. Call `Player::sendTrimData($data)` to replace it for a connected player. A `TrimDataPacket` takes pattern pairs of item identifier and pattern ID, and material triples of material ID, text color and item identifier. Custom entries also need matching client assets and server recipes.

## Environment attribute layers

Call `Player::sendEnvironmentAttributeLayers($layer)` with an `EnvironmentAttributeLayer` for a dimension. Use `setEnvironmentAttributeLayerSettings($name, $dimension, $settings)` to change its priority, blend weight, enabled state or transition pause state. Use `setEnvironmentAttributes($name, $dimension, $attribute)` or `removeEnvironmentAttributes($name, $dimension, $attributeName)` to change its contents.

Use an `EnvironmentAttributeValue` for a boolean, float, list of four RGBA channels or string. An `EnvironmentAttribute` can also take an `EnvironmentAttributeTransition` with a starting value, duration in ticks and world clock name. These types are in `raspberry\network\mcpe\protocol\types`. Choose attribute and noise names known to the client's content. Layers affect the recipient's client and can be sent again on reconnect.

## World clocks

RaspberryX registers the Overworld clock and its standard time markers when the player joins. The clock follows world time and the daylight-cycle rule. Use `World::getWorldClockState()` to read the current state.

Use `Player::sendWorldClockRegistry($clock)` to send the base clock together with plugin clocks for that player. Pass a `WorldClock` with a `WorldClockState` and optional `WorldClockMarker` entries. These types are in `raspberry\network\mcpe\protocol\types`. Use `WorldClock::idForName($name)` to derive the Bedrock ID for a clock or marker.

After sending the registry, use `syncWorldClockStates($state)`, `addWorldClockMarkers($clockId, $marker)`, or `removeWorldClockMarkers($clockId, $markerId)` to send changes. Clock times and marker periods are in ticks. Use `World::setTime()` or the daylight-cycle rule for server-wide time changes within the world.

## Debug drawings

Use `Player::addDebugMarker($position, $text, $argb, $milliseconds)` for a labeled cube and `Player::clearDebugMarkers()` to clear that player's marker cubes. Colors are ARGB integers such as `0xff33cc88`.

`Player::drawDebugLine($start, $end)` and `Player::drawDebugBox($position, $bounds)` draw in the player's current dimension and return a shape ID. Pass the box center as its position and its sizes along X, Y and Z as its bounds. Pass an optional color and lifetime in seconds. Use the returned ID as the last argument to update the shape, or pass it to `Player::removeDebugShape($id)`. A lifetime of zero keeps the shape until removed.

## Block updates

Use `Player::sendBlockChanges([[$x, $y, $z, $state], ...])` to send temporary block visuals to one player. Each entry uses a `BlockState`. Pass `layer: 1` for the secondary liquid layer. Send the current world block states to restore the view.

Use `World::setBlockWithActorTransition()` for a real block change linked to a moving actor. Pass `BlockActorTransition::BLOCK_TO_ACTOR` to show the actor as the block changes, or `ACTOR_TO_BLOCK` before closing an actor that becomes a block. The enum is in `raspberry\network\mcpe\protocol\types\block`.

## Locator bar

Players in the same world appear on the locator bar. Sneaking, invisibility, a worn pumpkin or mob head, and spectator mode conceal a player from it.

Use `Player::getLocatorBar()` to manage waypoints for one viewer.

```php
use raspberry\math\Vector3;

$locator = $player->getLocatorBar();
$waypoint = $locator->addWaypoint(new Vector3(100.5, 64.0, 20.5), color: 0xffffd354);
$locator->moveWaypoint($waypoint, new Vector3(120.5, 64.0, 20.5));
$locator->removeWaypoint($waypoint);
```

Waypoint colors use ARGB. Pass `texture`, `size`, or `dimension` to customize the icon and its destination dimension. Add waypoints after the player has joined.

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

## Forms and client effects

```php
use raspberry\form\Form;
use raspberry\player\Player;

$form = Form::simple("Shop", "Choose a category", ["Blocks", "Tools"]);
$player->sendForm($form, function(Player $player, ?int $button, ?int $reason) : void{
    if($button === 1){
        $player->sendMessage("Tools selected");
    }
});
```

A simple form returns the zero-based button index. A modal form created with `Form::modal($title, $content, $yes, $no)` returns a boolean. A custom form created with `Form::custom($title, $elements)` returns a list in element order. Each element uses Bedrock's custom form fields, such as `["type" => "toggle", "text" => "Enabled", "default" => true]`. If the form closes without an answer, the callback receives `null` and a reason of `Form::USER_CLOSED` or `Form::USER_BUSY`.

Call `Player::closeForms()` to return the player to the HUD from server forms. Each pending modal callback receives `null` and `Form::SERVER_CLOSED` once. The configured server settings form stays available when the player reopens settings.

Call `Player::setServerSettingsForm($customForm, $callback)` to supply a settings tab for that player. Pass `null` to clear it. Call `sendForm()` once the player has joined.

Use `Player::showDataDrivenScreen($screenId)` after the player joins to queue a screen already defined on the client. Keep the returned form ID to close that instance with `closeDataDrivenScreen($formId)`. Call `closeDataDrivenScreen()` to close all data-driven screens, or `reloadDataDrivenUI()` to request a client-side reload. To bind data already registered on the client, pass its instance ID as the second argument to `showDataDrivenScreen()`.

Listen for `raspberry\event\player\PlayerDataDrivenScreenClosedEvent` for a tracked screen's result. Match `getFormId()` to your request and inspect `getReason()` for reasons such as `USER_BUSY` or `INVALID_FORM`. The event also fires for tracked screens closed through the plugin API. [Microsoft's DDUI guide](https://learn.microsoft.com/en-us/minecraft/creator/documents/scripting/intro-to-ddui?view=minecraft-bedrock-stable)

Build a reactive form with `raspberry\form\DataDrivenForm`. Use unique keys for its labels, toggles, text fields, sliders, and buttons. Each player gets an independent instance. Change its values by form ID while it's open.

```php
use raspberry\form\DataDrivenForm;
use raspberry\player\Player;

$form = new DataDrivenForm("Settings");
$form->label("status", "Ready")
    ->toggle("music", "Music", true)
    ->button("reset", "Reset", static function(Player $player, int $formId) : void{
        $player->setDataDrivenFormValue($formId, "music", true);
        $player->setDataDrivenFormValue($formId, "status", "Reset");
    });

$formId = $player->showDataDrivenForm($form);
```

Read current field values with `getDataDrivenFormValue($formId, $key)`. The optional field change callback receives the player, form ID, and new value. A button callback can also receive the numeric click value as its third argument. Callbacks run while the form is open. Validate gameplay actions against the player's current server state.

| Task | API |
| --- | --- |
| Hide or reset HUD elements | `Player::setHudVisible(false, SetHudPacket::HOTBAR)`. Pass `true` to reset to client defaults. Omit the elements to affect the full HUD. |
| Set the fog stack | `Player::setFogStack(["minecraft:fog_hell"])`. The last entry has highest priority. Pass an empty list to clear the stack. |
| Shake or stop the camera | `Player::shakeCamera(0.75, 2.0)` or `Player::stopCameraShake()`. Duration is in seconds. |
| Play or stop a named sound | `Player::playSound("random.orb")` or `Player::stopSound("random.orb")`. `World::playSound($position, "random.orb")` plays it to players viewing the chunk. |

Use camera methods after the player joins. Preset names are available as constants on `raspberry\network\mcpe\protocol\types\CameraPreset`.

```php
use raspberry\math\Vector3;
use raspberry\network\mcpe\protocol\CameraInstructionPacket;
use raspberry\network\mcpe\protocol\types\CameraPreset;

$player->setCamera(CameraPreset::FREE, new Vector3(12.0, 100.0, -4.0), pitch: 25.0, yaw: 130.0, seconds: 2.0, easing: CameraInstructionPacket::IN_OUT_SINE);
$player->fadeCamera(0.5, 1.0, 2.0, 255, 64, 0);
// When the scene ends, restore the normal camera.
$player->clearCamera();
```

Use `registerCameraPreset(new CameraPreset("myplugin:lobby", CameraPreset::FREE, x: 12.0, y: 100.0, z: -4.0))` to add a preset for one player's session. Apply it by name with `setCamera("myplugin:lobby")`. A shot can also use `facing: new Vector3(...)` in place of pitch and yaw. Chunk streaming stays centered on the player.

Use `Player::setCameraAimAssist(new CameraAimAssist(xAngle: 25.0, yAngle: 35.0, distance: 8.0))` after activating a third-person, fixed-boom, follow-orbit or free camera. The method returns `false` if the camera type or connection state does not support it. Use `getCameraAimAssist()` to read active settings and `clearCameraAimAssist()` to disable them. Angles are in degrees, distance is in blocks, and omitted values use Bedrock defaults. Pass `CameraAimAssistTargetMode::DISTANCE` to select by distance.

To let the client opt into aim assist for a custom camera preset, pass `aimAssist: new CameraAimAssist(...)` to `CameraPreset`. The server uses the registered settings for the active camera preset or its parent. A plugin's explicit setting takes precedence. `CameraAimAssist` and `CameraAimAssistTargetMode` are in `raspberry\network\mcpe\protocol\types`. Leave `presetId` unset to use Bedrock's default targeting.

To define custom targeting, pass a `CameraAimAssistPreset` and its `CameraAimAssistCategory` objects to `Player::registerCameraAimAssistPreset()`. Both types are in `raspberry\network\mcpe\protocol\types`. Use the registered preset's name as `CameraAimAssist::presetId`. Categories define targeting priorities from 0 to 100, and the preset chooses categories for held items and the empty hand. The server adds plugin presets to the client's existing registry. Once registered, a category can be referenced by another preset without passing it again.

Use `Player::setCameraAimAssistActorPriorities(new CameraAimAssistActorPriority($presetIndex, $categoryIndex, $actorIndex, $priority))` to update actor priorities on that player's client. The type is in `raspberry\network\mcpe\protocol\types`. Use indices from the client's registered targeting data. Pass multiple entries to send them together after the client has received the referenced presets and categories.

Register a reusable camera path with `Player::registerCameraSpline(new CameraSpline("myplugin:flyover", 4.0, [$start, $end]))`. Control points are `Vector3` values in world coordinates. Pass `CameraSplineType::LINEAR` for linear interpolation or use the default Catmull-Rom interpolation. Optional keyframes are lists of `[progress, seconds, easing]` or `[rotationVector, seconds, easing]`. Progress ranges from 0 to 1, and `null` uses the default easing. Call `Player::playCameraSpline("myplugin:flyover")` to switch to the free camera and start playback. Call `clearCamera()` to restore the normal view.

HUD constants are in `raspberry\network\mcpe\protocol\SetHudPacket`.

Texture shifts use collection and step names from a compatible resource pack on the player's client. After the player joins, call `initializeTextureShift($collection, [$fromStep, $toStep])`, then `startTextureShift($collection, $fromStep, $toStep, $ticks)`. Use `syncTextureShift($collection, $fromStep, $toStep, $currentTicks, $totalTicks)` to send progress in ticks and `setTextureShiftEnabled($collection, $enabled)` to toggle the collection. Each method returns whether the update was queued for the player.

Use `Player::playTrackedSound("random.orb")` to get a handle for a single sound on that player. Pass the handle and a `ClientboundUpdateSoundDataPacket` constant to `Player::updateTrackedSound()`. `SET_VOLUME`, `SET_PITCH` and `SEEK` take one value, with seek in seconds. `FADE` takes a duration in seconds followed by the target volume. `PAUSE`, `RESUME` and `STOP` just take the handle and update type.

Call `Player::setInputLocks(UpdateClientInputLocksPacket::CAMERA | UpdateClientInputLocksPacket::JUMP)` to lock those client inputs. The mask replaces the previous mask. Use `getInputLocks()` to read it and pass `UpdateClientInputLocksPacket::NONE` to clear it. The client applies these locks to player input while world physics continue normally.

Use `Player::setControlScheme(ClientboundControlSchemeSetPacket::CAMERA_RELATIVE_STRAFE)` for camera-relative movement. `getControlScheme()` returns the session's selected scheme. Pass `ClientboundControlSchemeSetPacket::LOCKED_PLAYER_RELATIVE_STRAFE` to restore Bedrock's default.

Use `Entity::playAnimation("animation.creeper.swelling")` to start an animation available on the Bedrock client. Viewers of the entity receive the animation, and a player entity also receives its own animation. Optional arguments set the next state, blend-out time, stop expression, controller and MoLang version.

Use `Player::showCredits()` to open the Bedrock credits. `Player::isShowingCredits()` is true while the server awaits the client's completion. Listen for `PlayerCreditsFinishedEvent` to continue a plugin scene after the player finishes or skips the credits. The first End exit waits for that confirmation before starting the return to the Overworld.

Use `$viewer->showProfile($target->getXuid())` to open another player's Xbox profile on the viewer's client. It requires a valid XUID and a client that can display Xbox profiles.

Use `Player::playScreenAnimation($effectId)` after the player spawns to play a built-in Bedrock screen animation by numeric effect ID.

Use `Player::setGraphicsOverride($parameter, $biome, $value)` to change a rendering parameter for one player's client. Choose the parameter from `raspberry\network\mcpe\protocol\types\GraphicsOverrideParameterType` and use the client's biome identifier. Supply a float, a `Vector3`, or a list of `[$time, $vector]` keyframes according to the parameter. Pass `null` to restore the default. Rendering depends on the client's graphics mode and resource packs.

## Entity properties

Use `$viewer->setEntityPropertyOverride($chicken, "minecraft:climate_variant", "cold")` to override a registered entity property for one viewer. Pass `null` to remove that property override or call `clearEntityPropertyOverrides($chicken)` to clear them all.

Use `$viewer->sendMobPropertyChange($mob, $property, $value)` to send a named mob property change supported by that client's entity definition. It accepts a boolean, string, integer, or float. These methods require an entity the viewer can already see and affect that client's presentation.

## NPC dialogue

```php
use raspberry\entity\object\NPC;

$npc = new NPC($player->getWorld(), $player->getPosition()->add(2, 0, 0), "Trail Guide", "Which path?", ["North", "South"]);
$player->showNpcDialogue($npc);
```

NPCs can also be opened by interacting with them. Listen for `PlayerNpcDialogueResponseEvent` to handle a button press or dismissal. `getNpc()` identifies the NPC, and `getButtonIndex()` and `getButton()` return the button's index and label. Both return `null` on dismissal.

Use `Player::closeNpcDialogue()` to close the screen from a plugin. NPCs created this way live in memory. Recreate them when the world loads if they should survive a restart.

## Player session settings

Call `Player::setCommandsEnabled(false)` to disable slash commands for that client's session. Call it with `true` to restore the player's permission-filtered suggestions. `areCommandsEnabled()` reads the session flag. A plugin can set it in `PlayerLoginEvent` for the initial join.

Use `Player::getGraphicsMode()` and `getFilterProfanity()` to read client preferences. The graphics modes are in `raspberry\player\GraphicsMode`. A missing preference is `null`. `PlayerClientOptionsChangeEvent` exposes the previous and current values when the client reports a change. The profanity preference describes the client's settings.

Set `Player::setAllowFlight(true)` to grant flight for the session. Pass `false` to revoke it or `null` to restore the game mode's default. Read the effective permission with `getAllowFlight()` and the current flight state with `isFlying()`. Spectators always fly. Listen for `PlayerToggleFlightEvent` to cancel a client flight toggle.

`Player::setAutoJump()` and `setShowNameTags()` update the client's adventure settings. Use `getAutoJump()` and `getShowNameTags()` to read the values set by the server. The session sends these settings on join and after respawn.

## Client settings requests

`Player::getBedrockPermissionLevel()` returns the level shown in the Bedrock permissions menu. An operator with the matching `/op` or `/deop` permission can request Member or Operator for another online player. RaspberryX saves the role through its operator list and refreshes the target's abilities and commands. Listen for `PlayerPermissionChangeRequestEvent` to inspect or cancel the request. `getPlayer()` is the requester and `getTarget()` is the player whose role would change. Visitor and Custom requests are available through `getRequestedLevel()` and `getCustomPermissions()` for plugins that handle those modes themselves.

Listen for `PlayerCommandToggleRequestEvent` when an operator asks to enable or disable commands. Check `getRequestedEnabled()` and call `$event->setAllowed(true)` to apply it to that player's session. The server otherwise sends the current command setting back to the client. World template unlock requests are reserved for worlds using a template lock.

## Player armor

Use `Player::setArmorVisible(false)` to hide equipped armor from other players. This is a session setting and the armor still protects its wearer. Read it with `isArmorVisible()` and listen for `PlayerArmorVisibilityChangeEvent` to cancel client requests to change it.

Use `Player::wearArmor(ArmorInventory::SLOT_CHEST, $amount)` to apply durability wear to equipped armor. It uses the same Unbreaking and item break behavior as combat. The method returns whether the slot changed.

## Movement effects

Use `Player::isGliding()` to check whether a player is gliding with a usable elytra. Use `Player::sendMovementEffect(MovementEffectType::GLIDE_BOOST, $ticks)` to send a client movement effect for the given number of game ticks. The effect cases are in `raspberry\network\mcpe\protocol\types\MovementEffectType`.

Using a firework while gliding sends a boost for the rocket's lifetime. Plugins can cancel the launch through `ProjectileLaunchEvent`.

Use `Entity::broadcastMotionPredictionHint($motion, $onGround)` to send velocity and ground contact to the entity's viewers and its own client for player entities. This only sends a client prediction hint. Use `setMotion()` to change the entity's velocity.

Use `$entity->moveWithInterpolation($position, $yaw, $pitch, $ticks)` to move a non-player actor and smooth the update for its viewers. The server uses the destination immediately. The client uses the tick count for interpolation.

Use `$player->setMovementDebugEnabled(true)` to send the server's position to that player after each accepted movement update on foot. This is a session setting for clients with movement debug rendering. Pass `false` to stop sending the updates.

## Movement rewind

Call `$event->setMovementRewindEnabled(true)` from `PlayerLoginEvent` to request a 40-tick input history for that session. Read the negotiated setting with `Player::isMovementRewindEnabled()`. An opted-in player's cancelled `PlayerMoveEvent` uses a correction at the current input tick when the player stays on foot and in the same position. Ordinary movement checks and actual teleports continue to use the teleport path.

Call `Player::sendMovementCorrection($velocity)` to send the player's current server position and a corrected velocity to the client. Omit the velocity to send zero. The method returns whether a correction was queued. It needs a joined player with rewind enabled, a client input tick, and no pending teleport, mount or dimension transition.

## Client diagnostics

Listen for `raspberry\event\player\PlayerClientDiagnosticsEvent` to read measurements sent by a player who enables **Creator > Enable Client Diagnostics**. Use `$event->getReport()->averages["framesPerSecond"]` for FPS. The report also includes frame and tick timings, memory counters, and profiler data.

Listen for `raspberry\event\player\PlayerMovementPredictionSyncEvent` to inspect the client's response to movement corrections. `getActor()` identifies the player or vehicle they control. `getReport()` exposes the reported actor flags, bounding box, movement attributes, and flying state. Treat both events as client-reported data.

## Achievements and emotes

Use `raspberry\player\Achievements` for RaspberryX achievement IDs. `Player::awardAchievement(Achievements::MINE_WOOD)` checks prerequisites and records the unlock. `Player::hasAchievement($id)` and `Player::getAchievements()` read saved progress.

For a matching achievement, an eligible session receives a Bedrock award request. Use `Achievements::getBedrockId($id)` to look up its Bedrock ID, or `Player::sendBedrockAchievement($bedrockId)` to send a request directly. A successful send reports that the request was queued. The Bedrock client controls the unlock.

Call `Player::playEmote($id, $lengthTicks, $muteChat)` to play an emote identified by its UUID. `Player::getEquippedEmotes()` returns the UUIDs the client reported. Cancel `PlayerEmoteEvent` to suppress the server's playback.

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

## Matchmaking status

```php
use raspberry\player\MatchmakingState;

$player->setMatchmakingState(MatchmakingState::MATCHMAKING, "Duels");
```

Use `getMatchmakingState()` and `getMatchmakingDestination()` to read the player's current display state. Your plugin owns queue membership and match assignment. Publish `MATCH_FOUND` before calling `Player::transfer()`, or use `TIMED_OUT` if the queue expires.

When the player chooses Exit Queue, RaspberryX calls `raspberry\event\player\PlayerMatchmakingCancelEvent`. Use `getDestinationName()` to identify the queue, and remove the player from it in your listener. Cancel the event to keep the existing status. If accepted, the server sends `CANCELED` unless your plugin already published another status. Pass a `MatchmakingStateOptions` to include who triggered a status change.

## Party matchmaking

Use `Player::getPartyInfo()` to read the client's current party ID and leader flag. It returns `null` when the client reports no party. `PlayerPartyChangeEvent` supplies the old and new values through `getOldParty()` and `getNewParty()`. A client can report its party while it is joining. Treat this information as client-reported metadata for matchmaking UI.

```php
use raspberry\network\mcpe\protocol\types\PartyDestinationCookieIntent;

$player->sendPartyDestinationCookie($cookie, PartyDestinationCookieIntent::OPT_IN, "Duels");
```

Give each prompt a fresh opaque cookie of up to 2048 bytes and a destination name of up to 64 bytes. The supported intents are `NOTIFY`, `OPT_IN`, and `OPT_OUT`. A new prompt replaces the pending one for that player. Replies expire after 600 server ticks or when the player changes parties.

Listen for `PlayerPartyDestinationResponseEvent` to read the original cookie, intent and destination name, and the client's answer through `isAccepted()`. A matching response is consumed once. Your plugin controls the queue and calls `Player::transfer()` when the destination is ready.

## Server presence and Marketplace

Call `Player::setRichPresence($presenceId)` after the player joins to send a configured Xbox rich presence ID of up to 50 bytes. Pass `null` to restore the client's default presence.

On a partnered server, call `Player::setStoreEntryPoint($storeId, $storeName)` to set the store entry for this player. Pass `null` for the store ID to restore the default. Use `Player::showStoreOffer($offerId, $redirectType)` to ask the client to open a Marketplace offer, Dressing Room offer, or third-party server page. Pass a `raspberry\utils\UUID` and a `raspberry\network\mcpe\protocol\types\StoreOfferRedirectType`. Marketplace is the default redirect type.

These methods return whether the packet was queued. The client and its configured services determine which presence IDs and store offers are available.

## Online music playback

Listen for `raspberry\event\player\PlayerOnlineMusicRequestEvent` to handle a client's request for a named sound event. Read `getSoundEventName()` and call `setResponse(MusicPlaybackState::LOCAL)` if the sound is installed on the client. To use online content, call `setResponse(MusicPlaybackState::ONLINE, $track)` with an `OnlineMusicTrack` containing the shared metadata and playback JWTs issued by the audio service. RaspberryX returns `NOT_FOUND` when no listener supplies playback.

For a lookup performed outside the server tick, call `setResponse(MusicPlaybackState::PENDING)`. Start the lookup and keep the event if that call returns `true`. On the server thread, call `Player::completeOnlineMusicRequest($event, $state, $track)` when the lookup finishes. Requests time out after 200 ticks. A player can have up to 32 pending requests.

Use `Player::sendMusicPlaybackFailures()` with up to 28 `MusicPlaybackFailure` entries to show a Bedrock failure report to that player. The playback types are in `raspberry\player`.

## Signed audio content

Listen for `raspberry\event\player\PlayerAudioContentRegistrationEvent` to receive client submissions through `getRegistrations()`. The submissions need verification by your audio service. Check the signatures, content ID, player entitlement, and expiry before calling `Player::registerAudioContent($contentId, $track, $expiresAt)` with the verified `OnlineMusicTrack`. Pass the expiration as Unix seconds. Each player can have up to 64 registered tracks. Use `getRegisteredAudioContent()` to look one up and `unregisterAudioContent()` to remove it.

Call `Player::playAudioContent($track, $sound, $type)` with an authorized track and a `PlaySoundPacket` for position, volume, pitch, and other sound options. The playback type defaults to `AudioContentPlaybackType::SOUND`. The returned handle works with `updateTrackedSound()`.

## Inventory preferences

`Player::getInventoryOptions()` returns the saved inventory and crafting tabs, layouts and recipe filter. Pass a `raspberry\inventory\InventoryOptions` to `Player::setInventoryOptions()` to change those preferences and sync them to the client.

Use `Player::getFurnaceOptions(FurnaceOptions::SMOKER)` and `Player::setFurnaceOptions($type, $options)` to read and change furnace recipe book preferences. The furnace, blast furnace and smoker each have their own settings. Both getters return `null` until that player has preferences for the selected UI. Preferences are stored with player data and sent when the player joins.

## Script messages and settings commands

Use `Player::sendScriptMessage("myplugin:ready", $message)` to send data to a player whose client handles that identifier. Listen for `PlayerScriptMessageEvent` to receive matching messages. Read the sender with `getPlayer()`, the identifier with `getIdentifier()`, and the data with `getMessage()`. Message identifiers are limited to 256 bytes and messages to 32 KiB. Validate received data before using it in plugin actions.

Bedrock settings-menu commands from operators use the regular command dispatcher. `PlayerCommandEvent::isFromSettingsMenu()` identifies the packet source, and plugins can cancel or change the command as usual.

## Books and item picking

```php
use raspberry\item\Book;

$book = Book::createWritten("Welcome", "Server", ["Visit /spawn to get started."]);
$player->getInventory()->addItem($book);
```

Use `Book::createWritable()` for a book and quill and `Book::getPages()` to read either kind. Use `Book::copy($book, $count)` to create copies of a signed book and `Book::getGeneration($book)` to read its generation. A copy of a copy cannot be copied again. Listen for `raspberry\event\player\PlayerEditBookEvent` to cancel an edit or replace its result.

`Player::pickBlock($x, $y, $z)` selects a matching inventory item or creates it in Creative. `Player::pickActor($actorId)` picks a supported mob's spawn egg in Creative. Both methods return whether the pick succeeded.

In the crafting grid, signed books can be copied with blank books and quills. A patterned banner and a blank banner of the same base color yield two matching banners. For these recipes, `CraftItemEvent::getOutputs()` includes the copied data.

For an open stonecutter, `Player::getStonecutterRecipeIndex()` reads the selected recipe's zero-based UI index. It returns `-1` when there is no selection and `null` when the stonecutter is closed. `Player::setStonecutterRecipeIndex($index)` updates the selection for that player and accepts `-1` to clear it. It returns `false` if the screen is closed or that index is unavailable for the input.

# Building and installing

Download `build.php` from [PharBuilder](https://github.com/ByteForge88/PharBuilder) and move it into your plugin's source folder beside `plugin.yml`.

Drop the built `.phar` into the server's `plugins/` folder and restart.

# Logging:
`$this->getLogger()` has `debug()`, `info()`, `notice()`, `warning()`, `error()`, and `critical()`. The server's `debug-logging` setting controls debug output. Your messages show up with your plugin's name in front, like `[HelloWorld] HelloWorld is on`.
