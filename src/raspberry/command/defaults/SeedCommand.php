<?php

declare(strict_types=1);

namespace raspberry\command\defaults;

use raspberry\command\CommandBuilder;
use raspberry\command\CommandSender;

use raspberry\player\Player;

use raspberry\Server;

class SeedCommand extends CommandBuilder{

    protected function configure() : void{
        $this->setName("seed");
        $this->setDescription($this->text("command.manage.description.seed"));
        $this->setPermission("raspberry.command.seed");
    }

    public function onSent(CommandSender $sender, string $label, array $args) : void{
        $world = $sender instanceof Player ? $sender->getWorld() : Server::getInstance()->getWorldManager()->getDefaultWorld();

        $this->success($this->text("command.manage.seed", ["seed" => $world->getMetadata()->seed]));
    }
}
