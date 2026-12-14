<p align="center">
  <img src="https://raw.githubusercontent.com/ByteForge88/RaspberryX/stable/logo/logo_with_background.png" alt="RaspberryX" width="320">
</p>

# RaspberryX

RaspberryX is a vanilla-first server for Minecraft Bedrock Edition with its own PHP plugin API. PHP handles gameplay, networking, and plugins. Rust runs chunk generation, lighting, mob simulation, and other work on native workers. Python tools generate the checked-in Bedrock data.

**1.0.0-alpha2** is the second alpha release. It targets **Minecraft Bedrock 1.26.70 (protocol 2259)** on 64-bit Windows and Linux. World data and plugin APIs can change between alpha builds. Use a test world or back up your server data before upgrading.

Alpha 2 adds automatic crash dumps, client chunk caching, and plugin APIs for reactive forms, NPC dialogue, structure templates, and GameTests. [Alpha 2 changelog](changelogs/1.0.0-alpha2.md) · [Alpha 1 changelog](changelogs/1.0.0-alpha1.md)

## Getting started

RaspberryX requires 64-bit PHP 8.5.12 or later in the 8.5 series, with `webrtc`, `ffi`, `openssl`, `json`, `zlib`, and `phar`. Use PHP 8.5.13 or later in that series for the security fixes, and use the WebRTC extension built for that PHP binary.

### Install on Linux (x86-64)

The Linux bundle requires **glibc 2.43 or newer**. The install commands use `curl` and `unzip`. On a host with an older glibc, use a compatible 64-bit PHP 8.5 build with its matching WebRTC extension and build the native library for that host.

```bash
(
    set -e
    version=1.0.0-alpha2
    mkdir "RaspberryX-$version"
    cd "RaspberryX-$version"
    curl -fL -o RaspberryX.phar "https://github.com/ByteForge88/RaspberryX/releases/download/$version/RaspberryX.phar"
    curl -fL -o start.sh "https://raw.githubusercontent.com/ByteForge88/RaspberryX/$version/start.sh"
    curl -fL -o bin_linux.zip "https://github.com/ByteForge88/RaspberryX-PHPBinaries/releases/download/$version/bin_linux.zip"
    unzip -q bin_linux.zip
    chmod +x start.sh bin/php/php
    rm bin_linux.zip
)
```

Start the server with `./RaspberryX-1.0.0-alpha2/start.sh`.

### Install on Windows (x64)

The Windows PHP bundle requires the Microsoft Visual C++ Redistributable (x64). [Microsoft download](https://learn.microsoft.com/en-us/cpp/windows/latest-supported-vc-redist)

Run this in PowerShell from the folder where you want to install RaspberryX.

```powershell
& {
    $ErrorActionPreference = 'Stop'
    $version = '1.0.0-alpha2'
    $folder = "RaspberryX-$version"
    New-Item -ItemType Directory -Path $folder | Out-Null
    Invoke-WebRequest -UseBasicParsing "https://github.com/ByteForge88/RaspberryX/releases/download/$version/RaspberryX.phar" -OutFile "$folder\RaspberryX.phar"
    Invoke-WebRequest -UseBasicParsing "https://raw.githubusercontent.com/ByteForge88/RaspberryX/$version/start.cmd" -OutFile "$folder\start.cmd"
    Invoke-WebRequest -UseBasicParsing "https://github.com/ByteForge88/RaspberryX-PHPBinaries/releases/download/$version/bin_windows.zip" -OutFile "$folder\bin_windows.zip"
    Expand-Archive -LiteralPath "$folder\bin_windows.zip" -DestinationPath $folder
    Remove-Item -LiteralPath "$folder\bin_windows.zip"
}
```

Start the server with `.\RaspberryX-1.0.0-alpha2\start.cmd`.

### First start

Both install commands create a fresh `RaspberryX-1.0.0-alpha2` folder. To install manually, put `RaspberryX.phar` and your platform's launcher from the source archive in the same folder, then extract the matching ZIP there. On Linux, make both the launcher and PHP executable with `chmod +x start.sh bin/php/php`. [RaspberryX Alpha 2](https://github.com/ByteForge88/RaspberryX/releases/tag/1.0.0-alpha2) · [Alpha 2 binaries](https://github.com/ByteForge88/RaspberryX-PHPBinaries/releases/tag/1.0.0-alpha2)

1. Choose a language, review the license, and complete the setup wizard. Enter `2` or `skip` to use the defaults. The wizard writes `server.properties`.
2. Once the console says `Done`, use **Add Server** in Bedrock 1.26.70 with your Xbox account signed in. Enter the server's address and port. Use `127.0.0.1` when the game and server are on the same machine.

By default, the server is named `RaspberryX` and listens on port `19132` with 20 player slots, Survival mode, Normal difficulty, and the `pre-normal` generator. The server needs outbound HTTPS to `authorization.franchise.minecraft-services.net` at startup. NetherNet signaling uses TCP on the configured port, and the client also needs to reach the server's WebRTC connection. [NetherNet connection guide](https://mojang.github.io/bedrock-protocol-docs/guides/nether-net-onboarding-guide/)

Keep the PHAR, launcher, and platform binaries in this layout.

```text
RaspberryX-1.0.0-alpha2/
  RaspberryX.phar
  start.cmd                      Windows launcher
  start.sh                       Linux launcher
  bin/
    php/                         PHP runtime for your platform
    native/
      raspberry_native.dll       Windows
      libraspberry_native.so     Linux
```

The server creates `server.properties`, `worlds/`, `players/`, `plugins/`, `plugin_data/`, and `data/`. Use `help` in the console to list commands and `stop` to shut down cleanly.

## What's in Alpha 2

| Area | Available in this build |
| --- | --- |
| Worlds and dimensions | `pre-normal`, `old`, `flat`, and `void` Overworld generators. The Nether and End have terrain and working portal entry. Weather, lighting, random block ticks, and ticking areas run in worlds. |
| Survival | Block breaking and drops, crafting and furnace recipes, enchanting, anvil use, hunger, combat, effects, XP, totems, fishing, beds, boats, minecarts, and firework boosts while gliding. |
| Blocks and items | Waterlogging, falling blocks, crops, item frames, jukeboxes, cartography, and container and workstation interactions. Redstone includes wire, repeaters, comparators, pistons, and connected components. |
| Mobs | Natural spawning and a Rust mob engine with pathfinding and combat. Supported mobs include common farm animals, zombies, skeletons, spiders, creepers, and Endermen. Behavior varies by mob. |
| Server tools | Xbox authentication, resource packs, server transfers, operators, bans, allowlists, and administration commands. Player saves follow a stable UUID across name changes. PHP crash reports are saved to `crashdumps/`. |
| Plugins | PHAR loading, events, commands, permissions, scheduled tasks, config and resource files, virtual containers, reactive forms, NPC dialogue, scoreboards, boss bars, camera controls, and async SQLite and MySQL helpers. |

RaspberryX also has server-side achievements with saved progress and chat announcements. Xbox achievement credit remains managed by Xbox services.

### Alpha limitations

- Worlds use RaspberryX's own format. Existing Bedrock LevelDB worlds are unsupported.
- Modern Overworld generation, vanilla structure parity, boss fights, and full Nether and End progression are still in development.
- Mob behavior, block interactions, and command coverage are still being expanded.
- PHP plugins use the RaspberryX API. Bedrock behavior packs, the Bedrock Script API, and PocketMine-MP plugin compatibility are outside the scope of this release.

## Plugins

Put RaspberryX plugin PHARs in `plugins/`. Enabled plugins get a directory under `plugin_data/` for configuration and resources. For Alpha 2, set `api: 1.0.0-alpha2` in `plugin.yml`. [Plugin guide and API examples](https://github.com/ByteForge88/RaspberryX/blob/stable/PLUGINS.md)

## Building from source

Run [Composer](https://getcomposer.org/) with the PHP runtime above and make sure [Rust](https://rustup.rs/) is available in the build shell. Run these commands from the repository root.

```sh
composer install --no-dev --prefer-dist
composer make-native
composer make-server
```

`composer make-native` builds for the platform running PHP and Cargo, then copies the native library into `bin/native/`.

| Build platform | Native output |
| --- | --- |
| Windows with Windows PHP and Cargo | `bin/native/raspberry_native.dll` |
| Linux or WSL with Linux PHP and Cargo | `bin/native/libraspberry_native.so` |

`composer make-server` produces `RaspberryX.phar` with its dependencies and Bedrock data. The launchers also support a source checkout with dependencies installed and the native library built.

### Publishing Alpha 2

Create the `1.0.0-alpha2` tag on `stable` at the commit you built and attach `RaspberryX.phar` to the GitHub prerelease. Publish `bin_windows.zip` and `bin_linux.zip` separately with the PHP runtime, its matching WebRTC extension, and the native library built from that same revision. [Alpha 2 binaries](https://github.com/ByteForge88/RaspberryX-PHPBinaries/releases/tag/1.0.0-alpha2)

### Regenerating Bedrock data

The source build uses the checked-in data. To regenerate block data, command enums, or spawn rules for this release, use Python 3 and Mojang's Bedrock samples tag. [Bedrock samples v1.26.70.3](https://github.com/Mojang/bedrock-samples/releases/tag/v1.26.70.3)

```sh
python tools/generate-block-data.py --version 1.26.70.3
python tools/generate-command-enums.py --version 1.26.70.3
python tools/generate-spawn-rules.py --version 1.26.70.3
```

## Reporting issues

Include your OS, PHP version, Bedrock client version, and the steps to reproduce the issue. Attach the relevant console output, and note the generator and any active plugins if they matter to the issue. [RaspberryX issue tracker](https://github.com/ByteForge88/RaspberryX/issues)

When an uncaught exception or a PHP fatal error stops RaspberryX, look for `Crash dump saved to` in the console. The server saves a local text report in `crashdumps/` beside `RaspberryX.phar` or at the root of the source checkout. The report includes the error location, server, protocol, PHP and OS details, and a stack trace when available. Review the report for private information before attaching it to an issue.

Ask for help and follow development in the community server. [Join the RaspberryX Discord](https://discord.gg/JgKRvXKUFb)

## License

RaspberryX is licensed under the GNU Lesser General Public License v3.0. [License text](https://github.com/ByteForge88/RaspberryX/blob/stable/LICENSE)
