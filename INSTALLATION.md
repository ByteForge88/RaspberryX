# Installation

Follow this guide to install or update RaspberryX for Minecraft Bedrock 1.26.70 (protocol 2259). Alpha builds can change world data and plugin APIs, so back up your server data before upgrading.

The examples target `1.2.0-alpha2`. Use the same release tag for the PHAR and the runtime bundle. To install another release, set the `version` variable to its GitHub tag.

[Server releases](https://github.com/ByteForge88/RaspberryX/releases) · [PHP and native runtime bundles](https://github.com/ByteForge88/RaspberryX-PHPBinaries/releases)

## Getting started

RaspberryX `1.2.0-alpha2` requires 64-bit PHP 8.6.1 or later in the 8.6 series, with `webrtc`, `ffi`, `openssl`, `json`, `zlib`, and `phar`. The matching platform bundle supplies PHP 8.6.1, the WebRTC extension, and the native library.

### Install on Linux (x86-64)

The Linux bundle requires **glibc 2.43 or newer**. The install commands use `curl` and `unzip`. On a host with an older glibc, use a compatible 64-bit PHP build with its matching WebRTC extension and build the native library for that host.

```bash
(
    set -e
    version=1.2.0-alpha2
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

Start the server with `./RaspberryX-1.2.0-alpha2/start.sh`.

### Install on Windows (x64)

The Windows PHP bundle requires the Microsoft Visual C++ Redistributable (x64). [Microsoft download](https://learn.microsoft.com/en-us/cpp/windows/latest-supported-vc-redist)

Run this in PowerShell from the folder where you want to install RaspberryX.

```powershell
& {
    $ErrorActionPreference = 'Stop'
    $version = '1.2.0-alpha2'
    $folder = "RaspberryX-$version"
    New-Item -ItemType Directory -Path $folder | Out-Null
    Invoke-WebRequest -UseBasicParsing "https://github.com/ByteForge88/RaspberryX/releases/download/$version/RaspberryX.phar" -OutFile "$folder\RaspberryX.phar"
    Invoke-WebRequest -UseBasicParsing "https://raw.githubusercontent.com/ByteForge88/RaspberryX/$version/start.cmd" -OutFile "$folder\start.cmd"
    Invoke-WebRequest -UseBasicParsing "https://github.com/ByteForge88/RaspberryX-PHPBinaries/releases/download/$version/bin_windows.zip" -OutFile "$folder\bin_windows.zip"
    Expand-Archive -LiteralPath "$folder\bin_windows.zip" -DestinationPath $folder
    Remove-Item -LiteralPath "$folder\bin_windows.zip"
}
```

Start the server with `.\RaspberryX-1.2.0-alpha2\start.cmd`.

### First start

Both install commands create a fresh `RaspberryX-1.2.0-alpha2` folder. To install manually, put `RaspberryX.phar` and your platform's launcher from the source archive in the same folder, then extract the matching ZIP there. On Linux, make both the launcher and PHP executable with `chmod +x start.sh bin/php/php`. [1.2.0-alpha2 server](https://github.com/ByteForge88/RaspberryX/releases/tag/1.2.0-alpha2) · [1.2.0-alpha2 binaries](https://github.com/ByteForge88/RaspberryX-PHPBinaries/releases/tag/1.2.0-alpha2)

1. Choose a language, review the license, and complete the setup wizard. Enter `2` or `skip` to use the defaults. The wizard writes `server.properties`.
2. Once the console says `Done`, use **Add Server** in Bedrock 1.26.70 with your Xbox account signed in. Enter the server's address and port. Use `127.0.0.1` when the game and server are on the same machine.

By default, the server is named `RaspberryX` and listens on port `19132` with 20 player slots, Survival mode, Normal difficulty, and the `pre-normal` generator. The server needs outbound HTTPS to `authorization.franchise.minecraft-services.net` at startup. NetherNet signaling uses TCP on the configured port, and the client also needs to reach the server's WebRTC connection. [NetherNet connection guide](https://mojang.github.io/bedrock-protocol-docs/guides/nether-net-onboarding-guide/)

Keep the PHAR, launcher, and platform binaries in this layout.

```text
RaspberryX-1.2.0-alpha2/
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

### Select or rename the default world

`world-name=MyWorld` in `server.properties` selects `worlds/MyWorld/`. To rename that world, stop the server, rename its folder, and set `world-name` to the new folder name before starting again. RaspberryX updates the saved world name when it loads the folder. Saved player locations, maps, and lodestone links that still refer to the old folder name may need to be set again.

### Update an existing installation

Run `version` in the server console to check the installed version. If it is older than the release you want, run `stop` and paste the command for your platform into a terminal inside the folder containing `RaspberryX.phar`. The commands target `1.2.0-alpha2`. Set the version variable to the exact tag of the release you want.

Update the PHAR and runtime bundle together to get PHP 8.6.1 and the updated mob behavior. The updater keeps your worlds, players, plugins, and `server.properties` in place. It saves the previous PHAR, launcher, and `bin/` directory in a `raspberryx-backup.*` folder, including any custom PHP configuration. If you installed `bin/chunker-cli.jar`, the updater carries it forward.

#### Linux (x86-64)

```bash
(
    set -e
    version=1.2.0-alpha2

    if [ ! -f RaspberryX.phar ] || [ ! -f start.sh ] || [ ! -d bin ]; then
        echo 'Run this from your RaspberryX installation folder.' >&2
        exit 1
    fi

    stage=$(mktemp -d ./.raspberryx-update.XXXXXX)
    trap 'rm -rf -- "$stage"' EXIT
    curl -fL -o "$stage/RaspberryX.phar" "https://github.com/ByteForge88/RaspberryX/releases/download/$version/RaspberryX.phar"
    curl -fL -o "$stage/start.sh" "https://raw.githubusercontent.com/ByteForge88/RaspberryX/$version/start.sh"
    curl -fL -o "$stage/bin_linux.zip" "https://github.com/ByteForge88/RaspberryX-PHPBinaries/releases/download/$version/bin_linux.zip"
    unzip -q "$stage/bin_linux.zip" -d "$stage"

    if [ ! -f "$stage/bin/php/php" ] || [ ! -f "$stage/bin/native/libraspberry_native.so" ]; then
        echo 'The runtime archive is missing PHP or the native library.' >&2
        exit 1
    fi

    chmod +x "$stage/start.sh" "$stage/bin/php/php"
    if [ -f bin/chunker-cli.jar ] && [ ! -e "$stage/bin/chunker-cli.jar" ]; then
        cp -p bin/chunker-cli.jar "$stage/bin/"
    fi

    backup=$(mktemp -d ./raspberryx-backup.XXXXXX)
    cp -p RaspberryX.phar start.sh "$backup/"
    mv bin "$backup/"
    mv "$stage/bin" "$stage/RaspberryX.phar" "$stage/start.sh" .
    printf 'Updated to %s. Previous files are in %s.\n' "$version" "$backup"
)
```

#### Windows (x64)

```powershell
& {
    $ErrorActionPreference = 'Stop'
    $version = '1.2.0-alpha2'

    if (!(Test-Path -LiteralPath 'RaspberryX.phar' -PathType Leaf) -or
        !(Test-Path -LiteralPath 'start.cmd' -PathType Leaf) -or
        !(Test-Path -LiteralPath 'bin' -PathType Container)) {
        throw 'Run this from your RaspberryX installation folder.'
    }

    $suffix = [guid]::NewGuid().ToString('N')
    $stage = ".raspberryx-update.$suffix"
    $backup = "raspberryx-backup.$suffix"
    New-Item -ItemType Directory -Path $stage | Out-Null
    try {
        Invoke-WebRequest -UseBasicParsing "https://github.com/ByteForge88/RaspberryX/releases/download/$version/RaspberryX.phar" -OutFile "$stage\RaspberryX.phar"
        Invoke-WebRequest -UseBasicParsing "https://raw.githubusercontent.com/ByteForge88/RaspberryX/$version/start.cmd" -OutFile "$stage\start.cmd"
        Invoke-WebRequest -UseBasicParsing "https://github.com/ByteForge88/RaspberryX-PHPBinaries/releases/download/$version/bin_windows.zip" -OutFile "$stage\bin_windows.zip"
        Expand-Archive -LiteralPath "$stage\bin_windows.zip" -DestinationPath $stage

        if (!(Test-Path -LiteralPath "$stage\bin\php\php.exe" -PathType Leaf) -or
            !(Test-Path -LiteralPath "$stage\bin\native\raspberry_native.dll" -PathType Leaf)) {
            throw 'The runtime archive is missing PHP or the native library.'
        }

        if ((Test-Path -LiteralPath 'bin\chunker-cli.jar' -PathType Leaf) -and
            !(Test-Path -LiteralPath "$stage\bin\chunker-cli.jar")) {
            Copy-Item -LiteralPath 'bin\chunker-cli.jar' -Destination "$stage\bin"
        }

        New-Item -ItemType Directory -Path $backup | Out-Null
        Copy-Item -LiteralPath 'RaspberryX.phar', 'start.cmd' -Destination $backup
        Move-Item -LiteralPath 'bin' -Destination $backup
        Move-Item -LiteralPath "$stage\bin", "$stage\RaspberryX.phar", "$stage\start.cmd" -Destination '.' -Force
        Write-Host "Updated to $version. Previous files are in $backup."
    } finally {
        Remove-Item -LiteralPath $stage -Recurse -Force
    }
}
```

Start the server with `./start.sh` on Linux or `.\start.cmd` on Windows.

## Importing a Bedrock LevelDB world

RaspberryX detects a modern Bedrock LevelDB world at startup when it is selected as the default world. This works with the server PHAR or a source checkout.

1. Install the importer dependencies once using Python 3.14. On Windows, run `py -3.14 -m pip install amulet-leveldb==1.1.1 nbtlib==2.0.4`. On Linux, run `python3.14 -m pip install amulet-leveldb==1.1.1 nbtlib==2.0.4`.
2. Close the Bedrock server or game and copy the extracted world folder into your RaspberryX server's `worlds/` directory. It must contain `level.dat` and `db/CURRENT`.
3. Set `world-name` in `server.properties` to that folder's name. Start RaspberryX as usual. It converts the world before players can connect.

The converted world is stored in a `.raspberryx/` subfolder inside the selected world. Future starts load that copy directly. Back up the whole world folder to keep both saves. If Python is installed in a virtual environment or at a custom path, set `RASPBERRY_LEVELDB_PYTHON` to that Python executable before starting.

The importer converts saved Overworld, Nether, and End chunks, including block states, waterlogging, biomes, compatible block entities, and supported mobs. It preserves the seed, spawn, and time, and converts mob position, health, names, and supported age and equipment data. RaspberryX uses void terrain outside the imported Overworld chunks and its own generators for new Nether and End chunks. An incompatible block ID or state stops the import and reports the chunk in the console.

### Importing a Java Anvil world at startup

Install the same Python dependencies and make sure Java 17 or newer is on your PATH. Download the Chunker CLI JAR once and save it as `bin/chunker-cli.jar` in the server directory. [Chunker CLI 1.22.1](https://github.com/HiveGamesOSS/Chunker/releases/download/1.22.1/chunker-cli-1.22.1.jar)

Copy the extracted world with `level.dat` and `region/*.mca` into a fresh folder such as `worlds/hub-import/`. Set `world-name=hub-import` and start the server. RaspberryX runs Chunker to produce temporary Bedrock data, imports it into `.raspberryx/`, and loads that native save on later starts. The console reports conversion progress and any errors.

The original Anvil files stay in place. Java imports are subject to Chunker's block and entity support. Existing RaspberryX worlds take precedence when a folder already contains a native save.

PocketMine Anvil saves marked by PocketMine World Converter use Bedrock numeric block IDs. RaspberryX translates legacy slabs, rails, fences, and tall plants on a temporary copy before running Chunker.

### Player saves

Imported profiles carry compatible inventories, armor, offhand items, ender chests, XP, position, and personal spawn. RaspberryX uses an imported profile on first login when its Xbox XUID or authenticated Microsoft account ID matches. An existing RaspberryX player file takes precedence.

Records without a verified account link, including the local Bedrock player, go in `.raspberryx/bedrock-players/unassigned/` for an automatic import. To assign a record, verify who owns it and place a copy in `.raspberryx/bedrock-players/xuid/` named `<XUID>.dat`. Use the player's numeric Xbox XUID. For a manual import, `bedrock-players/` is directly inside the destination world.

These additions apply when converting from LevelDB. To migrate mobs and players from a source world you already converted, import the original Bedrock save under a new world name. Your earlier converted world and its edits stay in their own folder.

### Manual conversion

With the same dependencies installed, run this from a source checkout to convert into a separate, new world folder.

```sh
python tools/import-bedrock-world.py "path/to/BedrockWorld" "worlds/ImportedWorld"
```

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

### Publishing a release

1. Review the changes since the previous release. Add the changelog and update the README, feature and plugin guides, and the Windows and Linux install and update commands.
2. Set `ServerInfo::VERSION` to the lowercase release tag and `IS_DEVELOPMENT` to `false`. Build the PHAR and both native libraries from that commit on `stable`. Test the packaged version and runtime together, then tag the build commit.
3. Publish `bin_windows.zip` and `bin_linux.zip` under the same tag in the binaries repository. Include PHP, its matching WebRTC extension, and the native library in each archive.
4. Publish `RaspberryX.phar` on the server release. Describe the player-facing changes, supported Bedrock version, runtime requirements, and upgrade steps in the release notes. Verify the changelog, launcher, and three download links before announcing the release.

[PHP and native runtime bundles](https://github.com/ByteForge88/RaspberryX-PHPBinaries/releases)

### Regenerating Bedrock data

The source build uses the checked-in data. To regenerate block data, command enums, or spawn rules for this release, use Python 3 and Mojang's Bedrock samples tag. [Bedrock samples v1.26.70.3](https://github.com/Mojang/bedrock-samples/releases/tag/v1.26.70.3)

```sh
python tools/generate-block-data.py --version 1.26.70.3
python tools/generate-command-enums.py --version 1.26.70.3
python tools/generate-spawn-rules.py --version 1.26.70.3
```
