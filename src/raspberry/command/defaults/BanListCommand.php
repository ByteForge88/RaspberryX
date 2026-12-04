<?php

declare(strict_types=1);

namespace raspberry\command\defaults;

use raspberry\command\CommandBuilder;
use raspberry\command\CommandEnum;
use raspberry\command\CommandSender;
use raspberry\command\ParameterBuilder;

use raspberry\command\argument\EnumArgument;

use raspberry\player\AccessControl;

use raspberry\Server;

use function implode;

class BanListCommand extends CommandBuilder{

    protected function configure() : void{
        $this->setName("banlist");
        $this->setDescription($this->text("command.access.description.banlist"));
        $this->setPermission("raspberry.command.banlist");

        $builder = new ParameterBuilder(0);
        $builder->addArgument(0, new EnumArgument("type", new CommandEnum("BanlistType", ["players", "ips"]), true));
        $this->addParameterBuilder($builder);
    }

    public function onSent(CommandSender $sender, string $label, array $args) : void{
        $list = ($args["type"] ?? "players") === "ips" ? AccessControl::IP_BANS : AccessControl::BANS;
        $names = Server::getInstance()->getAccessControl()->getNames($list);

        $this->success($names === [] ? $this->text("command.access.empty") : implode(", ", $names));
    }
}
