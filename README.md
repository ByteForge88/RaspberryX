<p align="center">
  <img src="https://raw.githubusercontent.com/ByteForge88/RaspberryX/stable/logo/logo_with_background.png" alt="RaspberryX" width="320">
</p>

# RaspberryX

RaspberryX is a vanilla-first server for **Minecraft Bedrock 1.26.70 (protocol 2259)** with a PHP plugin API. PHP handles gameplay, networking, and plugins. Rust workers handle chunk generation, lighting, and mob simulation.

**Release `1.1.2-alpha2`** adds startup imports for compatible Bedrock LevelDB and Java Anvil worlds, including supported legacy PocketMine saves. Bedrock imports carry supported mobs and player saves into the converted world. [Release changelog](changelogs/1.1.2-alpha2.md)

| Guide | Contents |
| --- | --- |
| [Installation](INSTALLATION.md) | Install, update, or build the server on Windows or Linux |
| [Features](FEATURES.md) | Gameplay, server tools, and current limitations |
| [Plugin documentation](plugin_docs/README.md) | Write, package, and install PHP plugins |
| [Security](SECURITY.md) | Report a security issue privately |
| [Changelogs](changelogs) | Changes by release |

[Server PHAR](https://github.com/ByteForge88/RaspberryX/releases/tag/1.1.2-alpha2) · [PHP and native runtime bundles](https://github.com/ByteForge88/RaspberryX-PHPBinaries/releases/tag/1.1.2-alpha2)

## Reporting issues

Use the [security reporting guide](SECURITY.md) for vulnerabilities.

Include your OS, PHP version, Bedrock client version, and the steps to reproduce the issue. Attach the relevant console output, and note the generator and any active plugins if they matter to the issue. [RaspberryX issue tracker](https://github.com/ByteForge88/RaspberryX/issues)

When an uncaught exception or a PHP fatal error stops RaspberryX, look for `Crash dump saved to` in the console. The server saves a local text report in `crashdumps/` beside `RaspberryX.phar` or at the root of the source checkout. The report includes the error location, server, protocol, PHP and OS details, and a stack trace when available. Review the report for private information before attaching it to an issue.

Ask for help and follow development in the community server. [Join the RaspberryX Discord](https://discord.gg/JgKRvXKUFb)

## License

RaspberryX is licensed under the GNU Lesser General Public License v3.0. [License text](https://github.com/ByteForge88/RaspberryX/blob/stable/LICENSE)
