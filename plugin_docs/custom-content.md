# Custom items, blocks, and entities

[Plugin documentation](README.md)

The custom content API is available starting with `1.1.0-alpha2`. Set `load: STARTUP` in `plugin.yml` and register content in `onEnable()`. RaspberryX builds the content registries before opening worlds and sends them when players connect.

## Resources

Put a Bedrock resource pack inside the plugin PHAR under `resources/resource_pack/`, with `manifest.json` at the root of that folder.

```text
resources/resource_pack/
  manifest.json
  textures/
    item_texture.json
    terrain_texture.json
    items/arena_token.png
    blocks/arena_tile.png
    entity/arena_mascot.png
  entity/mascot.entity.json
  models/entity/mascot.geo.json
```

Use a resource pack manifest with distinct UUIDs for the header and resource module. Increment its version when you change assets so Bedrock downloads the updated pack. RaspberryX packages this directory and serves it as a required resource pack. Other files in the plugin's resources stay outside the pack.

In `item_texture.json`, use `"texture_name": "atlas.items"` and put `"arena_token": {"textures": "textures/items/arena_token"}` under `texture_data`. In `terrain_texture.json`, use `"texture_name": "atlas.terrain"` and put `"arena_tile": {"textures": "textures/blocks/arena_tile"}` under `texture_data`. The paths in atlas entries omit the PNG extension.

## Items and blocks

```php
protected function onEnable() : void{
    $content = $this->getServer()->getCustomContent();
    $content->registerPack($this);
    $content->registerItem("arena:token", "Arena Token", "arena_token", 16);
    $content->registerBlock("arena:tile", "Arena Tile", "arena_tile", 2.0);
}
```

Use your plugin's own identifier namespace. The `stackSize` argument to `registerItem()` sets the max stack size. The `hardness` argument to `registerBlock()` sets mining hardness. A registered block is a solid cube with a single state. A single texture key applies to every face. By default, mining the block drops its matching item.

Both registrations appear in Creative and can be given with `/give`. Plugins can use `new Item("arena:token")` or `$world->getBlockAt($x, $y, $z)->setType("arena:tile")`. Item data and block states save by identifier.

Use `durability` to make an item damageable. Durable items stack to one. `attackDamage` sets the base melee damage before armor and effects. A successful melee hit costs one use when both settings are present. `handheld: true` uses the handheld display pose.

```php
$content->registerItem("arena:blade", "Arena Blade", "arena_blade", durability: 320, attackDamage: 7, handheld: true);
$content->registerBlock("arena:pillar", "Arena Pillar", ["*" => "arena_pillar", "up" => "arena_cap", "down" => "arena_cap"], blastResistance: 12.0);
```

A texture map accepts `up`, `down`, `north`, `south`, `east`, and `west`. Use `*` for the remaining faces or supply all six. `blastResistance` controls how the block responds to server explosions. The default uses the usual fallback resistance for custom blocks.

### Interactions and light

```php
use raspberry\event\player\PlayerInteractEvent;
use raspberry\event\player\PlayerItemUseEvent;

$content->registerItem("arena:wand", "Arena Wand", "arena_wand",
    onUse: static function(PlayerItemUseEvent $event) : void{
        $event->getPlayer()->sendMessage("The wand glows.");
    },
    onUseOn: static function(PlayerInteractEvent $event) : bool{
        if($event->getBlock()->getName() !== "arena:lamp"){
            return false;
        }

        $event->getPlayer()->sendMessage("The lamp answers.");
        return true;
    },
    cooldownTicks: 20
);

$content->registerBlock("arena:lamp", "Arena Lamp", "arena_lamp", lightLevel: 12,
    onInteract: static function(PlayerInteractEvent $event) : bool{
        if(!$event->getItem()->isNull()){
            return false;
        }

        $event->getPlayer()->sendMessage("This lamp lights the arena.");
        return true;
    }
);
```

`onUse` handles an initial use-in-air action. `onUseOn` handles use on a block when the block leaves the click available to the item. The event exposes the clicked block state, coordinates, face, and held item. `onInteract` on a block runs before the held item's callback. Sneaking while holding an item bypasses the block callback. Return `true` to handle the click or `false` to allow the usual interaction to continue.

RaspberryX runs these callbacks after the corresponding cancellable player event. Callbacks can update the held slot through the player's inventory when they need to consume or replace an item. `lightLevel` accepts 0 through 15 and emits world light as soon as the block is placed.

`cooldownTicks` applies per player and item ID. Both item callbacks share it. An air use starts the cooldown immediately. Use on a block starts it when the callback returns `true`. Twenty ticks is one second at normal server speed.

### Block drops and XP

```php
use raspberry\item\Item;

$content->registerBlock("arena:ore", "Arena Ore", "arena_ore",
    drops: [new Item("arena:token", 2)],
    xp: 4
);
```

Register drop items before referring to them. Each drop is an item stack and can carry a custom name or other item data. Leave `drops` unset to drop the block itself, or use `[]` for no items. Custom drops go through the normal block loot rules. Mining XP follows `doTileDrops` and is skipped in Creative or with Silk Touch. Plugins can still edit rewards through `BlockBreakEvent`.

## Entities

Register a factory that constructs a plugin mob. Its `getNetworkTypeId()` and the `description.identifier` in its client entity JSON must match the registered identifier.

```php
use raspberry\entity\EntityFactory;
use raspberry\math\Vector3;
use raspberry\world\World;

$content->registerEntity("arena:mascot", static fn(World $world, Vector3 $position, float $yaw) : Mascot =>
    new Mascot($world, $position, $yaw), spawnEggIcon: "arena_mascot_egg", spawnEggName: "Mascot Egg");

$mob = EntityFactory::spawn("arena:mascot", $position);
```

`Mascot` is your plugin's `Mob` subclass. In the client entity JSON, reference its texture as `textures/entity/arena_mascot` and its geometry identifier from the model JSON. Define any custom animations or render controllers in the same resource pack. The PHP mob and existing Rust worker handle the entity's server behavior. Keep the plugin installed when loading worlds with its custom content.

Pass `spawnEggIcon` to register a spawn egg using an item atlas key. The egg above is `arena:mascot_spawn_egg` in Creative and `/give`. You can also summon the mob with `/summon arena:mascot`.

Pass an `onInteract` callback to handle player interaction on every instance of the registered mob, including mobs loaded from disk. Add these named arguments to the same `registerEntity()` call.

```php
onInteract: static function(\raspberry\event\player\PlayerInteractEntityEvent $event) : bool{
    $event->getPlayer()->sendMessage("Welcome to the arena!");
    return true;
},
interactText: "Talk to mascot"
```

The callback receives the player, the targeted entity, and the held item. Return `false` to continue to the mob's normal interaction. `interactText` sets the touch prompt and defaults to the client's Talk label.

Use the optional `drops` and `xp` arguments to set the mob's death rewards. Each argument defaults to the value provided by the mob class. Use `drops: []` for no items or `xp: 0` for no XP. Rewards follow `doMobLoot`, and XP requires a credited player kill. `EntityDeathEvent` can still change both rewards.
