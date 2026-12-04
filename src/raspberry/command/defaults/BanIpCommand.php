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

class BanIpCommand extends CommandBuilder{

    protected function configure() : void{
        $this->setName("ban-ip");
        $this->setDescription($this->text("command.access.description.ban-ip"));
        $this->setPermission("raspberry.command.ban-ip");

        $builder = new ParameterBuilder(0);
        $builder->addArgument(0, new StringArgument("target", suggestions: Server::getInstance()->getPlayerNameSuggestions()));
        $builder->addArgument(1, new MessageArgument("reason", true));
        $this->addParameterBuilder($builder);
    }

    public function onSent(CommandSender $sender, string $label, array $args) : void{
        $server = Server::getInstance();
        $target = $args["target"];
        $address = AccessControl::normalizeIp($target) ?? $server->getSessionByExactName($target)?->getRemoteIp();

        if($address === null){
            throw new CommandException("command.access.invalidIpOrPlayer");
        }

        $server->getAccessControl()->add(AccessControl::IP_BANS, $address, null, $args["reason"] ?? "");
        $server->disconnectBannedPlayers();

        $this->success($this->text("command.access.banned", ["target" => $address]));
    }
}
