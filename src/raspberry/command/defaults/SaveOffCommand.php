<?php

declare(strict_types=1);

namespace raspberry\command\defaults;

use raspberry\command\CommandBuilder;
use raspberry\command\CommandSender;

use raspberry\Server;

class SaveOffCommand extends CommandBuilder{

    protected function configure() : void{
        $this->setName("save-off");
        $this->setDescription($this->text("command.manage.description.save-off"));
        $this->setPermission("raspberry.command.save-off");
    }

    public function onSent(CommandSender $sender, string $label, array $args) : void{
        Server::getInstance()->setAutoSave(false);
        $this->success($this->text("command.manage.save.disabled"));
    }
}
