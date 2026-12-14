# Networking

[Plugin documentation](README.md)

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

## Client diagnostics

Listen for `raspberry\event\player\PlayerClientDiagnosticsEvent` to read measurements sent by a player who enables **Creator > Enable Client Diagnostics**. Use `$event->getReport()->averages["framesPerSecond"]` for FPS. The report also includes frame and tick timings, memory counters, and profiler data.

Listen for `raspberry\event\player\PlayerMovementPredictionSyncEvent` to inspect the client's response to movement corrections. `getActor()` identifies the player or vehicle they control. `getReport()` exposes the reported actor flags, bounding box, movement attributes, and flying state. Treat both events as client-reported data.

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

## Script messages and settings commands

Use `Player::sendScriptMessage("myplugin:ready", $message)` to send data to a player whose client handles that identifier. Listen for `PlayerScriptMessageEvent` to receive matching messages. Read the sender with `getPlayer()`, the identifier with `getIdentifier()`, and the data with `getMessage()`. Message identifiers are limited to 256 bytes and messages to 32 KiB. Validate received data before using it in plugin actions.

Bedrock settings-menu commands from operators use the regular command dispatcher. `PlayerCommandEvent::isFromSettingsMenu()` identifies the packet source, and plugins can cancel or change the command as usual.
