<p align="center">
  <img src="logo/logo_with_background.png" alt="RaspberryX" width="320">
</p>

<p align="center">
  <b>A vanilla-first server for Minecraft: Bedrock Edition, written in PHP Rust and Python.</b>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/Minecraft-Bedrock%201.26.60-62B47A?style=flat-square" alt="Minecraft Bedrock 1.26.60">
  <img src="https://img.shields.io/badge/PHP-8.5-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP 8.5">
  <img src="https://img.shields.io/badge/Rust-native-DEA584?style=flat-square&logo=rust&logoColor=black" alt="Rust">
  <img src="https://img.shields.io/badge/Python-3-3776AB?style=flat-square&logo=python&logoColor=white" alt="Python 3">
  <img src="https://img.shields.io/badge/status-alpha-C2185B?style=flat-square" alt="Status: alpha">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-LGPL--3.0-blue?style=flat-square" alt="License: LGPL-3.0"></a>
</p>

---

# RaspberryX

RaspberryX is a vanilla-first Minecraft Bedrock server with its own PHP plugin API. See the [plugin guide](PLUGINS.md) to build or port a plugin.

- PHP handles the server lifecycle, Bedrock packets, game interactions, redstone, commands, and plugins.
- Rust handles expensive work including chunk generation and encoding, lighting, and mob simulation.
- Python tools generate the checked-in Bedrock data.

This is a development build of **1.0.0-alpha1** for **Bedrock 1.26.60** (protocol **2225**).

# Getting started:
RaspberryX runs on 64-bit Windows and Linux. It needs PHP 8.5.12 or a later PHP 8.5 release with the webrtc, ffi, openssl, zlib and phar extensions, and the native library for your system. Use PHP 8.5.13 or a later PHP 8.5 release for current security fixes and make sure the WebRTC extension matches the PHP build.

1. Download `RaspberryX-<version>.zip` from the [releases](https://github.com/ByteForge88/RaspberryX/releases) and unzip it into an empty folder.
2. Download the PHP build for your system from [RaspberryX-PHPBinaries](https://github.com/ByteForge88/RaspberryX-PHPBinaries) and unzip it into `bin/php` inside that folder.
3. Start the server:
    - Windows: double click `start.cmd`
    - Linux: run `chmod +x start.sh` once, then `./start.sh`
4. Choose a language, review the license, and use guided setup or enter `2` or `skip` to use defaults. The default server name is `RaspberryX`, with Survival, Normal difficulty, 20 player slots, and port `19132`. The wizard writes `server.properties`.
5. Join with Minecraft Bedrock Edition 1.26.60.

The folder ends up like this:
```
RaspberryX.phar
start.cmd / start.sh
bin/php/...                       PHP from RaspberryX-PHPBinaries
bin/native/raspberry_native.dll   (Windows)
bin/native/libraspberry_native.so (Linux)
plugins/
plugin_data/                      plugin configs and saved resources
players/                          authenticated player saves
worlds/
data/                             server identity
server.properties
```

# Building from source:
You need the PHP build above, [Composer](https://getcomposer.org) and [Rust](https://rustup.rs).

```
composer install
composer make-native
composer make-server
```

`composer make-native` uses the OS running PHP and Cargo. Stop the server before replacing a loaded native library.

| Build environment | Output |
| --- | --- |
| Windows PowerShell or CMD with Windows PHP | `bin/native/raspberry_native.dll` |
| Linux or WSL with Linux PHP, Composer, and Rust | `bin/native/libraspberry_native.so` |

For a Windows and Linux release, build the same revision on both systems and stage both files in the release checkout's `bin/native/`.

- `composer make-server` creates `RaspberryX.phar` with Composer dependencies. The launchers use the source checkout when the PHAR is absent.
- `composer make-release` packages the PHAR, launchers, README, license notices, and available Windows and Linux native libraries. Stage `COPYING` and `COPYING.LESSER` in the repo root first. The PHP runtime is distributed separately.
- `composer make-plugin -- path/to/MyPlugin` builds a plugin PHAR. See [PLUGINS.md](PLUGINS.md).

### Regenerate Bedrock data

Run the Python generators from the repo root with the matching Mojang Bedrock sample release.

```sh
python tools/generate-block-data.py --version 1.26.60.5
python tools/generate-command-enums.py --version 1.26.60.5
python tools/generate-spawn-rules.py --version 1.26.60.5
```

# What's implemented:
### World
- Old, pre-normal, void and flat generators (biomes are climate based)
- Day and night cycle
- Weather: rain, snow and thunderstorms, snow layers and ice forming (lightning is partially done)
- Random block ticks, crops growing, saplings growing into trees, leaf decay and farmland (plants spreading is partially done)
- Ice, snow and frosted ice melting, copper oxidizing
- Water and lava flowing and mixing into obsidian, cobblestone, stone and basalt (flowing and bubble columns are partially done)
- Fire spreading, explosions and TNT
- Falling blocks like sand and gravel
- Light engine (sky light and block light)
- Blocks breaking when what holds them up is gone, neighbor updates
- Ticking areas and simulation distance

### Dimensions
- Nether portals light and teleport between the Overworld and Nether.
- Eyes activate End portal frames. Portal entry places players on an obsidian platform in the End.
- End terrain includes central and outer islands. Nether and End generation are still in development.

### Mobs
- Mob engine written in Rust: movement, pathfinding, goals, melee and ranged attacks, swimming, climbing, despawning
- Pig, cow, chicken, sheep and mooshroom (partially done)
- Zombie, husk, drowned, skeleton, stray, bogged, creeper, spider, cave spider, enderman, endermite, silverfish, slime and witch (some still partially done)
- Natural spawning from Mojang's spawn rules with mob caps, animals in new chunks (partially done)
- Snow golems, monster spawners, and spawn eggs
- Mobs burn in the sun, spiders climb walls, zombies turn into drowned, silverfish hide in infested blocks

### Player
- Totems of undying, offhand inventory, and player saves keyed by stable UUID
- Movement, attacking, armor, gamemodes, hunger, health, exp and levels, pvp, death and respawning
- Survival block breaking with break times checked by the server
- Food, potions (splash and lingering too) and chorus fruit
- Item drops and exp orbs (orbs fly to you and Mending repairs your stuff with them)
- Tipped and flaming arrows, snowballs, chicken egg variants, ender pearls, and thrown tridents
- Fishing with Bedrock's loot tables (fish, treasure, junk)
- Sleeping in beds and riding boats and minecarts (partially done)
- Effects (90% done)

### Entities
- Items, exp orbs, arrows, thrown items, splash and lingering potions with area effect clouds
- Fishing hooks, paintings, falling blocks and primed TNT
- Boats and minecarts (partially done)

### Enchantments
- Sharpness, Smite, Bane of Arthropods, Knockback, Fire Aspect, Looting
- Efficiency, Fortune, Silk Touch, Unbreaking, Mending
- Protection types, Thorns, Feather Falling, Respiration, Aqua Affinity, Depth Strider, Frost Walker, Soul Speed
- Power, Punch, Flame, Infinity, Lure, Luck of the Sea
- Curse of Binding and Curse of Vanishing
- Enchanting table, anvil (partially done) and grindstone

### Blocks
- Containers and workstations (chests, furnaces, crafting table, ect)
- Beds, signs, scaffolding, honey and slime blocks
- Sweet berries, cobwebs, powder snow and soul sand slowing you down
- Beacon and jukebox (partially done)
- Waterlogging, coral, connected fences and walls, stair shapes, and stems attaching to pumpkins and melons
- Bells, note blocks, item frames, dispensers, and droppers

### Redstone
- Redstone wire, repeaters, comparators, torches, lamps and observers
- Rails, tripwire and tripwire hooks, trapped chests, target block and lightning rod
- Redstone ore lighting up
- Pistons and sticky pistons (partially done)

### Commands
- clear, daylock, deop, effect, enchant, gamemode, gamerule, give, help, kick, list, op, plugins, save, say, setworldspawn, spawnpoint, stop, summon, teleport, tell, tickingarea, time, title, toggledownfall, version, weather and xp
- ban, ban-ip, banlist, pardon, pardon-ip, whitelist (alias allowlist), defaultgamemode, difficulty, kill, me, msg, particle, seed, transferserver, save-all, save-off, save-on, gc, status, and dumpmemory

### Server
- Login, Xbox auth, NetherNet and resource packs
- Packet batching, bans, whitelist, and server transfers

### Plugins
- Plugins load from .phar files
- Events, plugin commands, scheduled tasks, config files and permissions

# What needs implementing:
### World
- [ ] Modern overworld generator
- [ ] Structures: dungeons, mineshafts, villages, strongholds, temples and huts, ocean monuments, shipwrecks, ruined portals, pillager outposts, woodland mansions, ancient cities, trail ruins, trial chambers
- [ ] Fossils, geodes ect
- [ ] Structure saving and /locate
- [ ] Same seed gives the same world as Bedrock
- [ ] World border
- [ ] Vanilla world format (LevelDB)

### Dimensions
- [ ] Nether generation and structure parity
- [ ] End cities, gateways, exit portal progression, and remaining terrain parity

### Mobs
- [ ] Mobs avoiding and running away, flying mobs, mobs opening doors
- [ ] Mobs picking up items and wearing armor
- [ ] Riding, leashes, taming and sitting
- [ ] Passive mobs: rabbit, horses, donkey, mule, llama, camel, goat, frog, axolotl, turtle, armadillo, sniffer, fox, panda, polar bear, wolf, cat, ocelot, parrot, bee, strider, bat, allay, happy ghast, copper golem, squid, dolphin, fish, nautilus
- [ ] Hostile mobs: magma cube, phantom, guardians, zombie villager, illagers and ravager, blaze, ghast, piglins, hoglin, zoglin, zombified piglin, wither skeleton, shulker, warden, breeze, creaking, parched, camel husk, zombie nautilus
- [ ] Iron golem and remaining snow golem behavior
- [ ] Bosses: ender dragon and wither, boss bars
- [ ] Villagers: jobs, trading, schedules, breeding, raids, wandering trader
- [ ] Piglin bartering
- [ ] Trial spawners and vaults, patrols, structure spawns

### Entities
- [ ] Fireballs and wind charges
- [ ] Fireworks
- [ ] Finishing minecarts and boats
- [ ] Armor stands and remaining item frame behavior
- [ ] End crystals

### Items
- [ ] Finishing the crossbow and trident, shield and mace
- [ ] Elytra
- [ ] Maps, compass, recovery compass, lodestone and clock
- [ ] Books
- [ ] Name tags, leads, saddles and horse armor
- [ ] Brush, goat horn, spyglass, music discs and bundles

### Player
- [ ] Swimming and crawling
- [ ] Hardcore mode
- [ ] Scoreboards and sidebar
- [ ] Achievements (the old Java style ones since Xbox ones can't be given by a third party server)
- [ ] Respawn anchor

### Enchantments
- [ ] Swift Sneak
- [ ] Crossbow, trident and mace enchantments
- [ ] Anvil getting damaged when used

### Blocks
- [ ] Conduit, composter, and remaining cake and candle interactions
- [ ] Beehives and bee nests
- [ ] Chiseled bookshelf and decorated pot
- [ ] Suspicious sand and gravel
- [ ] Sculk blocks
- [ ] Turtle eggs, sniffer eggs and frogspawn
- [ ] Command blocks and structure blocks

### Redstone
- [ ] Finishing pistons and sticky pistons
- [ ] Comparator readings for every block
- [ ] Moving the redstone engine to Rust

### Loot
- [ ] Loot tables from Mojang's data (mob drops are hand written for now)
- [ ] Checking every block's drops against Bedrock
- [ ] Trade tables from Mojang's data

### Commands
- [ ] damage, replaceitem, loot
- [ ] setblock, fill, clone
- [ ] execute, function, schedule, tag
- [ ] testfor, testforblock, testforblocks, scoreboard
- [ ] playsound, stopsound, music, playanimation, camerashake, camera, fog, hud
- [ ] locate, spreadplayers, ride, mobevent, structure, place
- [ ] permission, setmaxplayers, reload, changesetting
- [ ] Every target selector argument

### Server
- [ ] Server permissions file
- [ ] Behavior packs and add-ons
- [ ] Script API (@minecraft/server)
- [ ] Player data in the vanilla format
- [ ] Chunk cache, query protocol
- [ ] Performance and stability

### Plugins
- [ ] More events
- [ ] Forms API
- [ ] Boss bar and scoreboard API
- [ ] Custom items and blocks
- [ ] More player API

# License:
RaspberryX is licensed under the [GNU Lesser General Public License v3.0](LICENSE), the LGPL lets plugins that only use RaspberryX's API pick their own license.
