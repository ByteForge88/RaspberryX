# Events

[Plugin documentation](README.md)

## Registering listeners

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

`ProjectileLaunchEvent` runs before registration in the world. It covers bow and crossbow shots, thrown potions, snowballs, eggs, ender pearls, XP bottles, tridents, block-launched rockets, Elytra boost rockets, ghast fireballs, and dispenser projectiles. Use `getEntity()` to change the projectile's initial motion. `getShooter()` and `getDispenser()` identify the source when present. For a dispenser firework, `FireworkRocket::getOwner()` and `getShooter()` return `null`. A bow or crossbow shot reaches this event after `EntityShootBowEvent` approves it.

For a `Fireball`, use `ExplosionPrimeEvent` to change the blast radius, disable block damage, or cancel the blast. The fireball's `getOwner()` returns the player after they deflect it.

### Common events
`PlayerTransferEvent` lets plugins cancel or change the transfer address, port, or message.

- **block**: BlockBreakEvent, BlockBurnEvent, BlockChangeEvent, BlockDetachEvent, BlockFadeEvent, BlockFallEvent, BlockFormEvent, BlockGrowEvent, BlockIgniteEvent, BlockPlaceEvent, BlockPlacementEvent, BlockSpreadEvent, LeavesDecayEvent, SignChangeEvent, StructureGrowEvent
- **entity**: EntityBlockChangeEvent, EntityCombustEvent, EntityDamageEvent, EntityDeathEvent, EntityDespawnEvent, EntityEffectAddEvent, EntityEffectRemoveEvent, EntityRegainHealthEvent, EntityShootBowEvent, EntitySpawnEvent, EntityTeleportEvent, EntityTrampleFarmlandEvent, ExplosionPrimeEvent, ItemSpawnEvent, ProjectileLaunchEvent
- **inventory**: CraftItemEvent, FurnaceBurnEvent, FurnaceSmeltEvent, InventoryCloseEvent, InventoryOpenEvent, InventoryTransactionEvent
- **player**: PlayerBedEnterEvent, PlayerBedLeaveEvent, PlayerBucketEmptyEvent, PlayerBucketFillEvent, PlayerChatEvent, PlayerClientOptionsChangeEvent, PlayerCommandEvent, PlayerCreditsFinishedEvent, PlayerDeathEvent, PlayerDropItemEvent, PlayerEmoteEvent, PlayerExhaustEvent, PlayerExperienceChangeEvent, PlayerGameModeChangeEvent, PlayerInteractEntityEvent, PlayerInteractEvent, PlayerItemConsumeEvent, PlayerItemHeldEvent, PlayerItemUseEvent, PlayerJoinEvent, PlayerJumpEvent, PlayerKickEvent, PlayerLoginEvent, PlayerMoveEvent, PlayerPickupItemEvent, PlayerPreLoginEvent, PlayerQuitEvent, PlayerRespawnEvent, PlayerToggleFlightEvent, PlayerToggleGlideEvent, PlayerToggleSneakEvent, PlayerToggleSprintEvent, PlayerToggleSwimEvent
- **plugin**: PluginEnableEvent, PluginDisableEvent
- **server**: DataPacketReceiveEvent, DataPacketSendEvent, ServerCommandEvent
- **world**: ChunkLoadEvent, ChunkUnloadEvent, ExplosionEvent, LightningStrikeEvent, SpawnChangeEvent, WeatherChangeEvent, WorldLoadEvent, WorldSaveEvent, WorldUnloadEvent

They're all in `raspberry\event\<folder>`, like `raspberry\event\player\PlayerJoinEvent`.

[Browse the event classes](../src/raspberry/event)
