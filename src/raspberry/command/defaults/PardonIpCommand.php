<?php

declare(strict_types=1);

namespace raspberry\command\defaults;

use raspberry\command\CommandBuilder;
use raspberry\command\CommandException;
use raspberry\command\CommandSender;
use raspberry\command\ParameterBuilder;

use raspberry\command\argument\StringArgument;

use raspberry\player\AccessControl;

use raspberry\Server;

class PardonIpCommand extends CommandBuilder{

    protected function configure() : void{
        $this->setName("pardon-ip");
        $this->setDescription($this->text("command.access.description.pardon-ip"));
        $this->setPermission("raspberry.command.pardon-ip");
        $this->setAliases(["unban-ip"]);

        $builder = new ParameterBuilder(0);
        $builder->addArgument(0, new StringArgument("address"));
        $this->addParameterBuilder($builder);
    }

    public function onSent(CommandSender $sender, string $label, array $args) : void{
        $address = AccessControl::normalizeIp($args["address"]) ?? throw new CommandException("command.access.invalidIp");

        if(!Server::getInstance()->getAccessControl()->remove(AccessControl::IP_BANS, $address, null)){
            $this->failure($this->text("command.access.missing", ["target" => $address]));
            return;
        }

        $this->success($this->text("command.access.removed", ["target" => $address]));
    }
}
