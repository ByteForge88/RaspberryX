# Custom items, blocks, and entities

[Plugin documentation](README.md)

Set `load: STARTUP` in your plugin.yml and register content in `onEnable()`. RaspberryX builds the content registries before opening worlds and sends them when players connect.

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

Use your plugin's own identifier namespace. The last argument to `registerItem()` sets the max stack size. The last argument to `registerBlock()` sets mining hardness. A registered block is a solid cube with a single state and one texture across all faces. It places using its matching item and drops that item when mined.

Both registrations appear in Creative and can be given with `/give`. Plugins can use `new Item("arena:token")` or `$world->getBlockAt($x, $y, $z)->setType("arena:tile")`. Item data and block states save by identifier.

## Entities

Register a factory that constructs a plugin mob. Its `getNetworkTypeId()` and the `description.identifier` in its client entity JSON must match the registered identifier.

```php
use raspberry\entity\EntityFactory;
use raspberry\math\Vector3;
use raspberry\world\World;

$content->registerEntity("arena:mascot", static fn(World $world, Vector3 $position, float $yaw) : Mascot =>
    new Mascot($world, $position, $yaw));

$mob = EntityFactory::spawn("arena:mascot", $position);
```

`Mascot` is your plugin's `Mob` subclass. In the client entity JSON, reference its texture as `textures/entity/arena_mascot` and its geometry identifier from the model JSON. Define any custom animations or render controllers in the same resource pack. The PHP mob and existing Rust worker handle the entity's server behavior. Keep the plugin installed when loading worlds with its custom content.
