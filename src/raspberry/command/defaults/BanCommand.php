<?php

declare(strict_types=1);

namespace raspberry\command\defaults;

use raspberry\command\CommandBuilder;
use raspberry\command\CommandException;
use raspberry\command\CommandSender;
use raspberry\command\ParameterBuilder;

use raspberry\command\argument\MessageArgument;
use raspberry\command\argument\StringArgument;

use raspberry\player\AccessControl;

use raspberry\Server;

class BanCommand extends CommandBuilder{

    protected function configure() : void{
        $this->setName("ban");
        $this->setDescription($this->text("command.access.description.ban"));
        $this->setPermission("raspberry.command.ban");

        $builder = new ParameterBuilder(0);
        $builder->addArgument(0, new StringArgument("name", suggestions: Server::getInstance()->getPlayerNameSuggestions()));
        $builder->addArgument(1, new MessageArgument("reason", true));
        $this->addParameterBuilder($builder);
    }

    public function onSent(CommandSender $sender, string $label, array $args) : void{
        $server = Server::getInstance();
        $name = AccessControl::normalizeName($args["name"]) ?? throw new CommandException("command.access.invalidName");
        $xuid = $server->getKnownPlayerXuid($name);

        $server->getAccessControl()->add(AccessControl::BANS, $name, $xuid, $args["reason"] ?? "");
        $server->disconnectBannedPlayers();

        $this->success($this->text("command.access.banned", ["target" => $name]));
    }
}
