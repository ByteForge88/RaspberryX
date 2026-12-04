<?php

declare(strict_types=1);

namespace raspberry\command\defaults;

use raspberry\command\CommandBuilder;
use raspberry\command\CommandSender;

use function gc_collect_cycles;

class GarbageCollectorCommand extends CommandBuilder{

    protected function configure() : void{
        $this->setName("gc");
        $this->setDescription($this->text("command.manage.description.gc"));
        $this->setPermission("raspberry.command.gc");
    }

    public function onSent(CommandSender $sender, string $label, array $args) : void{
        $this->success($this->text("command.manage.gc", ["cycles" => gc_collect_cycles()]));
    }
}
