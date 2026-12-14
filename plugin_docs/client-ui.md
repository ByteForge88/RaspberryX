# Client interface

[Plugin documentation](README.md)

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

## Debug drawings

Use `Player::addDebugMarker($position, $text, $argb, $milliseconds)` for a labeled cube and `Player::clearDebugMarkers()` to clear that player's marker cubes. Colors are ARGB integers such as `0xff33cc88`.

`Player::drawDebugLine($start, $end)` and `Player::drawDebugBox($position, $bounds)` draw in the player's current dimension and return a shape ID. Pass the box center as its position and its sizes along X, Y and Z as its bounds. Pass an optional color and lifetime in seconds. Use the returned ID as the last argument to update the shape, or pass it to `Player::removeDebugShape($id)`. A lifetime of zero keeps the shape until removed.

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

## NPC dialogue

```php
use raspberry\entity\object\NPC;

$npc = new NPC($player->getWorld(), $player->getPosition()->add(2, 0, 0), "Trail Guide", "Which path?", ["North", "South"]);
$player->showNpcDialogue($npc);
```

NPCs can also be opened by interacting with them. Listen for `PlayerNpcDialogueResponseEvent` to handle a button press or dismissal. `getNpc()` identifies the NPC, and `getButtonIndex()` and `getButton()` return the button's index and label. Both return `null` on dismissal.

Use `Player::closeNpcDialogue()` to close the screen from a plugin. NPCs created this way live in memory. Recreate them when the world loads if they should survive a restart.
