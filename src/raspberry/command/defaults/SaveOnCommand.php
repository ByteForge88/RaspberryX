<?php

declare(strict_types=1);

namespace raspberry\command\defaults;

use raspberry\command\CommandBuilder;
use raspberry\command\CommandSender;

use raspberry\Server;

class SaveOnCommand extends CommandBuilder{

    protected function configure() : void{
        $this->setName("save-on");
        $this->setDescription($this->text("command.manage.description.save-on"));
        $this->setPermission("raspberry.command.save-on");
    }

    public function onSent(CommandSender $sender, string $label, array $args) : void{
        Server::getInstance()->setAutoSave(true);
        $this->success($this->text("command.manage.save.enabled"));
    }
}
