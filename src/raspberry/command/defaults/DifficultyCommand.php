<?php

declare(strict_types=1);

namespace raspberry\command\defaults;

use raspberry\command\CommandBuilder;
use raspberry\command\CommandEnum;
use raspberry\command\CommandException;
use raspberry\command\CommandSender;
use raspberry\command\ParameterBuilder;

use raspberry\command\argument\EnumArgument;

use raspberry\Server;

use raspberry\world\Difficulty;

class DifficultyCommand extends CommandBuilder{

    protected function configure() : void{
        $this->setName("difficulty");
        $this->setDescription($this->text("command.manage.description.difficulty"));
        $this->setPermission("raspberry.command.difficulty");

        $builder = new ParameterBuilder(0);
        $builder->addArgument(0, new EnumArgument("difficulty", new CommandEnum("Difficulty", ["peaceful", "easy", "normal", "hard", "p", "e", "n", "h", "0", "1", "2", "3"])));
        $this->addParameterBuilder($builder);
    }

    public function onSent(CommandSender $sender, string $label, array $args) : void{
        $difficulty = Difficulty::fromString($args["difficulty"]) ?? throw new CommandException("command.manage.difficulty.invalid");
        Server::getInstance()->setDifficulty($difficulty);

        $this->success($this->text("command.manage.changed", ["value" => $difficulty->getName()]));
    }
}
