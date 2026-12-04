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

class PardonCommand extends CommandBuilder{

    protected function configure() : void{
        $this->setName("pardon");
        $this->setDescription($this->text("command.access.description.pardon"));
        $this->setPermission("raspberry.command.pardon");
        $this->setAliases(["unban"]);

        $builder = new ParameterBuilder(0);
        $builder->addArgument(0, new StringArgument("name"));
        $this->addParameterBuilder($builder);
    }

    public function onSent(CommandSender $sender, string $label, array $args) : void{
        $server = Server::getInstance();
        $name = AccessControl::normalizeName($args["name"]) ?? throw new CommandException("command.access.invalidName");
        $xuid = $server->getKnownPlayerXuid($name);

        if(!$server->getAccessControl()->remove(AccessControl::BANS, $name, $xuid)){
            $this->failure($this->text("command.access.missing", ["target" => $name]));
            return;
        }

        $this->success($this->text("command.access.removed", ["target" => $name]));
    }
}
