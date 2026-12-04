<?php

declare(strict_types=1);

namespace raspberry\command\defaults;

use raspberry\command\CommandBuilder;
use raspberry\command\CommandSender;
use raspberry\command\ParameterBuilder;

use raspberry\command\argument\MessageArgument;

use raspberry\Server;

class MeCommand extends CommandBuilder{

    protected function configure() : void{
        $this->setName("me");
        $this->setDescription($this->text("command.manage.description.me"));
        $this->setPermission("raspberry.command.me");

        $builder = new ParameterBuilder(0);
        $builder->addArgument(0, new MessageArgument("action"));
        $this->addParameterBuilder($builder);
    }

    public function onSent(CommandSender $sender, string $label, array $args) : void{
        Server::getInstance()->broadcastMessage("* " . $sender->getName() . " " . $args["action"]);
    }
}
