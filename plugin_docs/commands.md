# Commands and permissions

[Plugin documentation](README.md)

## Commands

There's two ways to make a command.

**1. In plugin.yml**: put it under `commands:` and handle it in `onCommand()` in your main class as shown in [the main class example](getting-started.md#the-main-class). `$args` is the words typed after the command. Return `false` and the player gets a syntax error like vanilla.

**2. Your own command class (preferred method)**: extend `PluginOwnedCommand` and register it with `registerCommand()`. This way you get real Bedrock command arguments, so players get autocomplete and the client checks the types for you.
```php
<?php

declare(strict_types=1);

namespace hello\command;

use raspberry\command\CommandSender;
use raspberry\command\ParameterBuilder;

use raspberry\command\argument\IntArgument;
use raspberry\command\argument\TargetArgument;

use raspberry\plugin\PluginOwnedCommand;

use raspberry\player\Player;

class HealCommand extends PluginOwnedCommand{

    protected function configure() : void{
        $this->setName("heal");
        $this->setDescription("Heals players");
        $this->setPermission("helloworld.command.heal");
        $this->setAliases(["h"]);

        $builder = new ParameterBuilder(0);
        $builder->addArgument(0, new TargetArgument("player", true));
        $builder->addArgument(1, new IntArgument("amount", true));
        $this->addParameterBuilder($builder);
    }

    public function onSent(CommandSender $sender, string $label, array $args) : void{
        /** @var list<Player> $players */
        $players = $this->targetsOrSelf($sender, $args, "player");

        foreach($players as $player){
            $player->setHealth($player->getHealth() + ($args["amount"] ?? $player->getMaxHealth()));
            $this->success("Healed " . $player->getName());
        }
    }
}
```

- Everything goes in `configure()`: the name, description, permission, aliases and what it takes. No constructor, register it with `new HealCommand($this)`
- `onSent()` runs it with what each argument read, by name
- A `ParameterBuilder` is one way to type the command, the number you give it is its place in the list (0 first). Add as many as you need with `addParameterBuilder()`
- `addArgument(position, argument)` puts an argument at a spot. Give one spot more than one argument and the player can type either one, like `/gamemode` takes a name or a number at 0
- A builder can have its own permission with `setPermission()`, players without it don't see that way to type it
- Pass `true` after the name to make it optional, nothing required can come after an optional one
- A target gives you a list of players, so `@a` and `@p` work. `targetsOrSelf()` gives you the sender when it was left out
- Send results with `$this->success()` and `$this->failure()`. Plain text, or a `new Translation("commands.give.success", [...])` so the player sees it in their language. They go back to the player as the command's output like vanilla, failures in red
- Throw a `CommandException` to stop and show a failure, like `throw new CommandException("commands.generic.noTargetMatch")`
- Not for the console? Check `$sender instanceof Player` in `onSent()` and throw
- If another plugin already has the name, yours becomes `/yourplugin:heal`

### Arguments
| Argument | Typed like | You get |
|---|---|---|
| `IntArgument` | `64` | int |
| `FloatArgument` | `1.5` | float |
| `RelativeValueArgument` | `90`, `~`, `~-15` | `RelativeValue`, use `->from($origin)` |
| `WildcardIntArgument` | `5` or `*` | int, or null for `*` |
| `BoolArgument` | `true` | bool |
| `StringArgument` | `word` or `"two words"` | string |
| `TargetArgument` | `Steve`, `@a[r=10]` | list of players, or the text with `resolve: false` |
| `WildcardTargetArgument` | same, or `*` for everyone | list of players |
| `PositionArgument` | `10 64 ~2`, `^ ^ ^5` | Vector3 |
| `BlockPositionArgument` | `10 64 -3` | Vector3 of the block |
| `MessageArgument` | rest of the line, `@a` becomes names | string |
| `RawTextArgument` | rest of the line as typed | string |
| `CommandLineArgument` | another command, like after `/execute run` | string |
| `JsonArgument` | `{"rawtext":[]}` | array |
| `BlockStatesArgument` | `["open_bit"=true]` | array |
| `IntegerRangeArgument` | `5`, `1..5`, `..5` | `["min" => ?int, "max" => ?int]` |
| `OperatorArgument` | `+=` | string |
| `CompareOperatorArgument` | `>=` | string |
| `EquipmentSlotArgument` | `slot.weapon.mainhand` | string |
| `FilePathArgument` | `folder/name` | string |
| `PostfixArgument` | `5L` | int |
| `EnumArgument` | one of a `CommandEnum`'s values | string |
| `KeywordArgument` | one fixed word, like `facing` | string |
| `ItemArgument` | `diamond` | the item id |
| `EffectArgument` | `speed` | Effect |
| `EnchantmentArgument` | `sharpness` | Enchantment |
| `EntityTypeArgument` | `zombie` | the entity id |
| `GameModeArgument` | `creative`, `c` | GameMode |
| `CommandNameArgument` | a command's name | string |

Make your own by extending `Argument`: `accepts()` says if the text is the right kind and `read()` turns it into what you get.

### Command overloads
Every way to type the command is its own `ParameterBuilder`. A fixed word like `set` is just a `KeywordArgument`:
```php
protected function configure() : void{
    $this->setName("warp");

    $set = new ParameterBuilder(0);
    $set->setPermission("helloworld.command.warp.set");
    $set->addArgument(0, new KeywordArgument("action", "WarpSet", ["set", "make"]));
    $set->addArgument(1, new StringArgument("name"));
    $this->addParameterBuilder($set);

    $go = new ParameterBuilder(1);
    $go->addArgument(0, new StringArgument("name"));
    $this->addParameterBuilder($go);
}

public function onSent(CommandSender $sender, string $label, array $args) : void{
    if(isset($args["action"])){
        $this->success("Set warp " . $args["name"]);
    }else{
        $this->success("Warped to " . $args["name"]);
    }
}
```
- `/warp set home` and `/warp make home` use the first one, `/warp home` the second
- They're tried in order, the first one that fits wins
- The 2nd thing in `KeywordArgument` is how it looks in the client, `/time add` is `<mode: TimeModeAdd>`

## Permissions

Check permissions with `hasPermission()`. Under `permissions` in the manifest, `true` grants everyone access, `false` requires an explicit grant, `op` includes the console, `notop` applies to non-operator players, and `console` is for the console. A typed command overload can have its own permission.

Create an attachment when granting or denying a permission for the session. The server refreshes the player's command suggestions when permissions change.

```php
$attachment = $player->addAttachment($this);
$attachment->setPermission("helloworld.command.heal", true);

// Call this when the grant expires.
$attachment->remove();
```
