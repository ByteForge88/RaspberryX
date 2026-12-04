<?php

declare(strict_types=1);

namespace raspberry\command\defaults;

use raspberry\command\CommandBuilder;
use raspberry\command\CommandSender;
use raspberry\command\ParameterBuilder;

use raspberry\command\argument\TargetArgument;

class KillCommand extends CommandBuilder{

    protected function configure() : void{
        $this->setName("kill");
        $this->setDescription($this->text("command.manage.description.kill"));
        $this->setPermission("raspberry.command.kill");

        $builder = new ParameterBuilder(0);
        $builder->addArgument(0, new TargetArgument("target", true));
        $this->addParameterBuilder($builder);
    }

    public function onSent(CommandSender $sender, string $label, array $args) : void{
        foreach($this->targetsOrSelf($sender, $args, "target") as $target){
            if($target !== $sender && !$sender->hasPermission("raspberry.command.kill.other")){
                $this->failure($this->text("command.manage.kill.other"));
                continue;
            }

            $target->kill();
            $this->success($this->text("command.manage.killed", ["player" => $target->getName()]));
        }
    }
}
