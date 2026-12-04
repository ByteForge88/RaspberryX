<?php

declare(strict_types=1);

namespace raspberry\command\defaults;

use raspberry\command\CommandBuilder;
use raspberry\command\CommandException;
use raspberry\command\CommandSender;
use raspberry\command\ParameterBuilder;

use raspberry\command\argument\StringArgument;

use raspberry\Server;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

use function count;
use function date;
use function gc_status;
use function json_encode;
use function memory_get_peak_usage;
use function memory_get_usage;
use function preg_match;

class DumpMemoryCommand extends CommandBuilder{

    protected function configure() : void{
        $this->setName("dumpmemory");
        $this->setDescription($this->text("command.manage.description.dumpmemory"));
        $this->setPermission("raspberry.command.dumpmemory");

        $builder = new ParameterBuilder(0);
        $builder->addArgument(0, new StringArgument("name", true));
        $this->addParameterBuilder($builder);
    }

    public function onSent(CommandSender $sender, string $label, array $args) : void{
        $name = $args["name"] ?? date("Y-m-d_H-i-s");
        if(preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $name) !== 1){
            throw new CommandException("command.manage.dumpmemory.invalid");
        }

        $server = Server::getInstance();
        $path = Path::join($server->getDataPath(), "memory_dumps", $name . ".json");
        $filesystem = new Filesystem();

        if($filesystem->exists($path)){
            throw new CommandException("command.manage.dumpmemory.exists");
        }

        $filesystem->dumpFile($path, json_encode([
            "uptimeSeconds" => $server->getUptime(),
            "php" => [
                "usedBytes" => memory_get_usage(),
                "allocatedBytes" => memory_get_usage(true),
                "peakUsedBytes" => memory_get_peak_usage(),
                "peakAllocatedBytes" => memory_get_peak_usage(true),
                "garbageCollector" => gc_status()
            ],
            "server" => [
                "players" => $server->getOnlinePlayerCount(),
                "worlds" => count($server->getWorldManager()->getWorlds()),
                "sessions" => count($server->getSessions())
            ]
        ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");

        $this->success($this->text("command.manage.dumpmemory.saved", ["path" => "memory_dumps/" . $name . ".json"]));
    }
}
