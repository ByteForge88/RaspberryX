# Players and entities

[Plugin documentation](README.md)

## Interactive lobby mobs

```php
use raspberry\entity\EntityFactory;
use raspberry\entity\EntityIds;
use raspberry\world\Position;

$mob = EntityFactory::spawn(EntityIds::PIG, new Position($x + 0.5, $y, $z + 0.5, $world));

if($mob !== null){
    $mob->setNameTag("Arena Duels");
    $mob->setStationary();
    $mob->setInvulnerable();
    $mob->setLookAtPlayers();
}
```

The factory spawns registered mob types and returns `null` for an unknown identifier. A stationary mob stays in place and can turn, teleport, and receive interaction events. With `setLookAtPlayers()`, the worker turns it toward the closest non-spectator player within eight blocks. For a specific target, call `setLookAtPlayers(false)` and `lookAt($player->getEyePosition())`. Use `setNameTag("", false)` to clear the name or `setStationary(false)` to restore movement.

Use `PlayerInteractEntityEvent` for use interactions and `EntityDamageEvent` for hits. In the latter, read `getSource()->getAttacker()` to find the player, and check which mob was clicked before running your minigame logic. Invulnerable mobs still raise the event. Use `EntityFactory::getRegistered()` to see which mob types plugins can spawn.

The world saves the mob's name and stationary, look, and invulnerability settings. Its runtime ID can change on reload. Call `close()` to remove a mob the plugin no longer needs.

Use [Custom content](custom-content.md#entities) to register a mob type with its own model, spawn egg, interaction prompt, or death rewards.

## Player skins

Use `Player::setSkin($skin)` with a `raspberry\entity\Skin` to update a player's appearance for clients in the player list. Listen for `PlayerSkinChangeEvent` to inspect, replace, or cancel changes made through the client's skin picker. A relayed picker update is marked untrusted so the receiving client's trusted-skin preference applies.

## Actor identifiers and XP visuals

Use `Server::getActorIdentifierRegistry()` to look up actor identifiers by name with `get($id)` or list them with `getAll()`. Plugins with matching resource packs can call `register(new ActorIdentifier($id, $runtimeId, $baseId))` before players join. Each identifier and type runtime ID must be unique. The registry is sent at join and describes actor types the client can recognize. The vanilla entries come from the BDS 1.26.70.3 join packet.

Call `Player::sendExperienceOrbVisual($position, $amount)` to send an orb visual to one player. The amount controls the orb size. For collectable XP, use `ExperienceOrb::award($world, $position, $amount)`.

## Entity properties

Use `$viewer->setEntityPropertyOverride($chicken, "minecraft:climate_variant", "cold")` to override a registered entity property for one viewer. Pass `null` to remove that property override or call `clearEntityPropertyOverrides($chicken)` to clear them all.

Use `$viewer->sendMobPropertyChange($mob, $property, $value)` to send a named mob property change supported by that client's entity definition. It accepts a boolean, string, integer, or float. These methods require an entity the viewer can already see and affect that client's presentation.

## Player session settings

Call `Player::setCommandsEnabled(false)` to disable slash commands for that client's session. Call it with `true` to restore the player's permission-filtered suggestions. `areCommandsEnabled()` reads the session flag. A plugin can set it in `PlayerLoginEvent` for the initial join.

Use `Player::getGraphicsMode()` and `getFilterProfanity()` to read client preferences. The graphics modes are in `raspberry\player\GraphicsMode`. A missing preference is `null`. `PlayerClientOptionsChangeEvent` exposes the previous and current values when the client reports a change. The profanity preference describes the client's settings.

Set `Player::setAllowFlight(true)` to grant flight for the session. Pass `false` to revoke it or `null` to restore the game mode's default. Read the effective permission with `getAllowFlight()` and the current flight state with `isFlying()`. Spectators always fly. Listen for `PlayerToggleFlightEvent` to cancel a client flight toggle.

`Player::setAutoJump()` and `setShowNameTags()` update the client's adventure settings. Use `getAutoJump()` and `getShowNameTags()` to read the values set by the server. The session sends these settings on join and after respawn.

## Client settings requests

`Player::getBedrockPermissionLevel()` returns the level shown in the Bedrock permissions menu. An operator with the matching `/op` or `/deop` permission can request Member or Operator for another online player. RaspberryX saves the role through its operator list and refreshes the target's abilities and commands. Listen for `PlayerPermissionChangeRequestEvent` to inspect or cancel the request. `getPlayer()` is the requester and `getTarget()` is the player whose role would change. Visitor and Custom requests are available through `getRequestedLevel()` and `getCustomPermissions()` for plugins that handle those modes themselves.

Listen for `PlayerCommandToggleRequestEvent` when an operator asks to enable or disable commands. Check `getRequestedEnabled()` and call `$event->setAllowed(true)` to apply it to that player's session. The server otherwise sends the current command setting back to the client. World template unlock requests are reserved for worlds using a template lock.

## Movement effects

Use `Player::isGliding()` to check whether a player is gliding with a usable elytra. Use `Player::sendMovementEffect(MovementEffectType::GLIDE_BOOST, $ticks)` to send a client movement effect for the given number of game ticks. The effect cases are in `raspberry\network\mcpe\protocol\types\MovementEffectType`.

Using a firework while gliding sends a boost for the rocket's lifetime. Plugins can cancel the launch through `ProjectileLaunchEvent`.

Use `Entity::broadcastMotionPredictionHint($motion, $onGround)` to send velocity and ground contact to the entity's viewers and its own client for player entities. This only sends a client prediction hint. Use `setMotion()` to change the entity's velocity.

Use `$entity->moveWithInterpolation($position, $yaw, $pitch, $ticks)` to move a non-player actor and smooth the update for its viewers. The server uses the destination immediately. The client uses the tick count for interpolation.

Use `$player->setMovementDebugEnabled(true)` to send the server's position to that player after each accepted movement update on foot. This is a session setting for clients with movement debug rendering. Pass `false` to stop sending the updates.

## Movement rewind

Call `$event->setMovementRewindEnabled(true)` from `PlayerLoginEvent` to request a 40-tick input history for that session. Read the negotiated setting with `Player::isMovementRewindEnabled()`. An opted-in player's cancelled `PlayerMoveEvent` uses a correction at the current input tick when the player stays on foot and in the same position. Ordinary movement checks and actual teleports continue to use the teleport path.

Call `Player::sendMovementCorrection($velocity)` to send the player's current server position and a corrected velocity to the client. Omit the velocity to send zero. The method returns whether a correction was queued. It needs a joined player with rewind enabled, a client input tick, and no pending teleport, mount or dimension transition.

## Achievements and emotes

Use `raspberry\player\Achievements` for RaspberryX achievement IDs. `Player::awardAchievement(Achievements::MINE_WOOD)` checks prerequisites and records the unlock. `Player::hasAchievement($id)` and `Player::getAchievements()` read saved progress.

For a matching achievement, an eligible session receives a Bedrock award request. Use `Achievements::getBedrockId($id)` to look up its Bedrock ID, or `Player::sendBedrockAchievement($bedrockId)` to send a request directly. A successful send reports that the request was queued. The Bedrock client controls the unlock.

Call `Player::playEmote($id, $lengthTicks, $muteChat)` to play an emote identified by its UUID. `Player::getEquippedEmotes()` returns the UUIDs the client reported. Cancel `PlayerEmoteEvent` to suppress the server's playback.
