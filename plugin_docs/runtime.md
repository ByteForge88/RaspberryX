# Plugin runtime

[Plugin documentation](README.md)

## Scheduler

Tasks run on the server's ticks, 20 ticks is 1 second.
```php
$scheduler = $this->getScheduler();

$scheduler->scheduleTask($task);                          //next tick
$scheduler->scheduleDelayedTask($task, 20 * 5);           //in 5 seconds
$scheduler->scheduleRepeatingTask($task, 20);             //every second
$scheduler->scheduleDelayedRepeatingTask($task, 100, 20); //every second after 5 seconds
```
Use `new ClosureTask(fn() => ...)` for small stuff, or extend `Task` and put your code in `onRun()`. Every schedule gives you a `TaskHandler`, call `cancel()` on it to stop the task. `onCancel()` runs when it's cancelled, also when your plugin gets disabled.

## Config and files

- `getConfig()` gives you `config.yml` from your data folder. The first time it gets copied from `resources/config.yml`
- Config has `get()`, `getString()`, `getInt()`, `getBool()`, `getArray()`, `set()`, `remove()` and `save()`
- `saveDefaultConfig()` copies bundled `config.yml` when the data folder has no config yet. Use `saveConfig()` to save edits.
- `saveResource("lang/en.yml")` copies one bundled resource. Pass `true` as the second argument to replace an existing copy. `getResource()` and `getResources()` expose bundled paths.
- `getDataFolder()` returns `plugin_data/<YourPlugin>/` with a trailing slash. For a database, use `$this->getDataFolder() . "database/database.db"` after creating its parent directory.
- `reloadConfig()` reads the config again if someone changed it while the server is running

## Logging

`$this->getLogger()` has `debug()`, `info()`, `notice()`, `warning()`, `error()`, and `critical()`. The server's `debug-logging` setting controls debug output. Your messages show up with your plugin's name in front, like `[HelloWorld] HelloWorld is on`.
