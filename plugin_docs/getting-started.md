# Getting started

[Plugin documentation](README.md)

RaspberryX plugins are written in PHP and packed into a .phar file. If you made PocketMine-MP plugins before some things will look familiar, but the API is different so PocketMine plugins will NOT work here.

RaspberryX is in alpha. Set `api` to the oldest RaspberryX version that provides the methods your plugin uses. The example targets `1.2.0-alpha2`. Plugins for this release run on PHP 8.6.1 or a later PHP 8.6 release.

## Plugin layout

A plugin is a folder that looks like this:
```
HelloWorld/
 - plugin.yml
 - src/
    - Main.php
    - command/HealCommand.php
 - resources/
    - config.yml
```

`src/` has your classes and `resources/` has files you want to ship with the plugin (config, lang files ect). `resources/` is optional.

## plugin.yml

This tells the server what your plugin is.
```yml
name: HelloWorld
main: hello\Main
version: 1.0.0
api: 1.2.0-alpha2
src-namespace-prefix: hello
description: Says hi to players
author: you

commands:
  hello:
    description: Says hello back
    usage: /hello [name]
    permission: helloworld.command.hello

permissions:
  helloworld.command.hello:
    description: Lets you use /hello
    default: true
  helloworld.command.heal:
    description: Lets you use /heal
    default: op
```

| Key | What it does |
| --- | --- |
| `name` | Your plugin's name, letters, digits, spaces, `_`, `.` and `-` only |
| `main` | Your main class with its namespace, it can't be in the `raspberry` namespace |
| `version` | Your plugin's version |
| `api` | The server API versions your plugin is made for, it loads when the major version is the same and the server isn't older |
| `src-namespace-prefix` | The namespace of the classes right in `src/`, leave it out if `src/` has the namespace folders in it |
| `description`, `author`, `authors`, `website` | Info about your plugin |
| `depend` | Plugins that have to be there and enabled first |
| `softdepend` | Plugins that get enabled first if they are there |
| `loadbefore` | Plugins your plugin gets enabled before |
| `load` | `POSTWORLD` (default) or `STARTUP` if you need to be enabled before the world loads |
| `commands` | Commands with their description, usage, permission and aliases |
| `permissions` | Permission definitions. Defaults are `true`, `false`, `op`, `notop`, and `console`. Use `children` to declare grants or denials tied to a parent permission. |

## The main class

Your main class extends `PluginBase`. The loader constructs your plugin and runs its lifecycle hooks. Add `join-message: "Welcome to the server!"` to `resources/config.yml` for this example.
```php
<?php

declare(strict_types=1);

namespace hello;

use raspberry\plugin\PluginBase;
use raspberry\plugin\PluginCommand;

use raspberry\command\CommandSender;

use raspberry\event\Listener;
use raspberry\event\Priority;
use raspberry\event\EventPriority;
use raspberry\event\block\BlockBreakEvent;
use raspberry\event\player\PlayerJoinEvent;

use raspberry\scheduler\ClosureTask;

use hello\command\HealCommand;

class Main extends PluginBase implements Listener{

    protected function onEnable() : void{
        $this->saveDefaultConfig();
        $this->getServer()->getPluginManager()->registerEvents($this, $this);
        $this->registerCommand("heal", new HealCommand($this));

        $this->getScheduler()->scheduleRepeatingTask(new ClosureTask(function() : void{
            $this->getServer()->broadcastMessage("Remember to drink water");
        }), 20 * 60 * 5);

        $this->getLogger()->info("HelloWorld is on");
    }

    public function onJoin(PlayerJoinEvent $event) : void{
        $event->getPlayer()->sendMessage($this->getConfig()->getString("join-message"));
    }

    #[Priority(EventPriority::HIGH)]
    public function onBreak(BlockBreakEvent $event) : void{
        if($event->getBlock()->getName() === "minecraft:bedrock"){
            $event->cancel();
        }
    }

    public function onCommand(CommandSender $sender, PluginCommand $command, array $args) : bool{
        if($command->getName() === "hello"){
            $sender->sendMessage("Hello " . ($args[0] ?? $sender->getName()) . "!");
            return true;
        }

        return false;
    }
}
```

- `onLoad()` runs when your plugin is loaded, before any plugin is enabled
- `onEnable()` runs after the data folder is created. Register listeners and commands and schedule tasks here.
- `onDisable()` runs when the server stops or your plugin gets disabled. The server removes your tasks, listeners, commands, and permission attachments afterward.

`Main::getInstance()` returns the plugin instance from `onLoad()` onward. On an ordinary class, `SingletonTrait` constructs the instance on first access when there are no required constructor arguments. If arguments are required, the class must register its instance with the protected `setInstance()` method.

## Building and installing

Download `build.php` from [PharBuilder](https://github.com/ByteForge88/PharBuilder) and move it into your plugin's source folder beside `plugin.yml`.

Drop the built `.phar` into the server's `plugins/` folder and restart.
