<?php

declare(strict_types=1);

namespace raspberry\command\defaults;

use raspberry\command\CommandBuilder;
use raspberry\command\CommandSender;
use raspberry\command\ParameterBuilder;

use raspberry\command\argument\GameModeArgument;

use raspberry\Server;

class DefaultGamemodeCommand extends CommandBuilder{

    protected function configure() : void{
        $this->setName("defaultgamemode");
        $this->setDescription($this->text("command.manage.description.defaultgamemode"));
        $this->setPermission("raspberry.command.defaultgamemode");

        $builder = new ParameterBuilder(0);
        $builder->addArgument(0, new GameModeArgument("mode"));
        $this->addParameterBuilder($builder);
    }

    public function onSent(CommandSender $sender, string $label, array $args) : void{
        $mode = $args["mode"];
        Server::getInstance()->setDefaultGameMode($mode);

        $this->success($this->text("command.manage.changed", ["value" => $mode->getName()]));
    }
}
