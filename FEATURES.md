# Features

This list follows the `stable` branch. See the [1.2.0-alpha2 changelog](changelogs/1.2.0-alpha2.md) for the changes in this release.

## Gameplay and server features

| Area | Features |
| --- | --- |
| Worlds and dimensions | `pre-normal`, `old`, `flat`, and `void` Overworld generators. The Nether and End have terrain and working portal entry. Weather, lighting, random block ticks, and ticking areas run in worlds. |
| Survival | Block breaking and drops, crafting and furnace recipes, enchanting, anvil use, hunger, combat, effects, XP, totems, fishing, beds, boats, minecarts, and fireworks. Craft firework stars with shapes, trails, twinkles, and fade colors, then combine stars into Flight 1–3 rockets. Launch rockets from blocks or dispensers, fire them from a crossbow, or boost while gliding. |
| Blocks and items | Waterlogging, falling blocks, crops, item frames, jukeboxes, cartography, and container and workstation interactions. Redstone includes wire, repeaters, comparators, and pistons. Arrows and tridents can hold wooden buttons down. Projectiles can trigger wooden and weighted pressure plates and target blocks. |
| Mobs | Natural spawning and a Rust mob engine with pathfinding and combat. Supported mobs include common farm animals, aquatic mobs, zombies, skeletons, spiders, creepers, Endermen, and ghasts. Players can hit ghast fireballs back at the attacker. |
| Server tools | Xbox authentication, resource packs, server transfers, operators, bans, allowlists, and administration commands. Player saves follow a stable UUID across name changes. PHP crash reports are saved to `crashdumps/`. |
| Plugins | PHAR loading, events, commands, permissions, editable block placement, custom items, blocks and mobs with plugin resource packs, interaction callbacks, item cooldowns, block and mob rewards, block light emission, entity spawn eggs, interactive lobby mobs, scheduled tasks, config and resource files, virtual containers, reactive forms, NPC dialogue, scoreboards, boss bars, camera controls, and async SQLite and MySQL helpers. |

Splash and lingering potions affect mobs. Ender pearls and bottles o’ enchanting use their own impact effects, and players can deflect wind charges. Crouching raises a shield in either hand to block attacks, and axe hits temporarily disable it. Combine a plain shield and a banner in the crafting grid to decorate the shield.

RaspberryX also has server-side achievements with saved progress and chat announcements. Xbox achievement credit remains managed by Xbox services.

Mace smashes deal more damage as you fall farther and cancel the fall distance already traveled. Wind Burst launches you upward so you can chain another smash. Breach cuts armor damage reduction by 15 percentage points per level, while Protection and Resistance still apply.

Jump in midair with a usable Elytra to glide. Flight wears the Elytra down to one durability in Survival. Fast wall impacts cause kinetic damage, and steep dives can cause fall damage on landing.

Note blocks use Bedrock instruments, including copper horns and mob-head sounds. A head plays its own sound while the note block retains its tuned pitch.

Pistons respond to short redstone pulses with Bedrock timing. Moving slabs and piston heads push entities with their collision shapes, horizontal honey blocks carry riders, and slime blocks launch players, mobs, and loose items.

Comparators read the contents and rotation of regular and glow item frames through their backing block.

## World editing

- Structure blocks store their editor settings with the world. Plugins can register `.mcstructure` templates and respond to template requests.
- Creative operators can edit impulse, repeating, and chain command blocks. RaspberryX saves the settings with the chunk. Command execution and command block minecart editing are still in development.

## Networking and administration

- Compatible clients can reuse chunk blobs. Plugins can opt individual players into on-demand subchunks when the native encoder supports them.
- Public builds check GitHub for a newer release once at startup. The console and players receive a notice when an update is available.
- Successful `/op` commands show the source and recipient in the console and in operator chat. `/gamemode` skips players already in the requested mode.

## More plugin APIs

- Plugins can set item names, lore, enchantments, durability, and saved item data. They can edit block placement faces and states, inspect mining drops, and change mining XP. [Plugin API guides](plugin_docs/README.md)
- Registered mobs can serve as stationary lobby actors. The Rust worker turns them toward nearby players when the plugin enables that behavior. [Players and entities](plugin_docs/players.md#interactive-lobby-mobs)
- Mount equipment screens let plugins define accepted items for saddle and armor slots. Merchant screens support plugin-defined offers with one or two payments and optional stock limits.
- Matchmaking can show queue status, read client-reported party details, and prompt players about a destination. Plugins control queue membership and server transfers.
- Plugins can read client diagnostics and settings requests, issue movement corrections, and control environment effects, scores, boss bars, and NPC dialogue.

[Browse the plugin documentation](plugin_docs/README.md)

## World imports

- The default world can be imported from compatible Bedrock LevelDB, including terrain in all three dimensions, supported mobs, and player data. [Bedrock import setup](INSTALLATION.md#importing-a-bedrock-leveldb-world)
- Java Anvil and supported legacy PocketMine worlds import with Chunker installed. The server preserves the source files and reuses the converted save on later starts. [Anvil import setup](INSTALLATION.md#importing-a-java-anvil-world-at-startup)

## Alpha limitations

- Modern Overworld generation, vanilla structure parity, boss fights, and full Nether and End progression are still in development.
- Mob behavior, block interactions, and command coverage are still being expanded.
- PHP plugins use the RaspberryX API. Bedrock behavior packs, the Bedrock Script API, and PocketMine-MP plugin compatibility are outside the scope of this release.
