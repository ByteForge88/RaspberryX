<?php

declare(strict_types=1);

namespace raspberry\command\defaults;

use raspberry\command\CommandBuilder;
use raspberry\command\CommandSender;

use raspberry\Server;

use function count;
use function memory_get_usage;
use function sprintf;

class StatusCommand extends CommandBuilder{

    protected function configure() : void{
        $this->setName("status");
        $this->setDescription($this->text("command.manage.description.status"));
        $this->setPermission("raspberry.command.status");
    }

    public function onSent(CommandSender $sender, string $label, array $args) : void{
        $server = Server::getInstance();

        $this->success($this->text("command.manage.status", [
            "players" => $server->getOnlinePlayerCount(),
            "max" => $server->getMaxPlayers(),
            "worlds" => count($server->getWorldManager()->getWorlds()),
            "uptime" => $server->getUptime(),
            "tps" => sprintf("%.2f", $server->getTicksPerSecondAverage()),
            "mspt" => sprintf("%.2f", $server->getTickTimeAverage()),
            "memory" => sprintf("%.1f", memory_get_usage(true) / 1048576)
        ]));
    }
}