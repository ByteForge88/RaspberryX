<?php

declare(strict_types=1);

namespace raspberry\command;

abstract class CommandBuilder extends Command{

    public function __construct(){
        parent::__construct();
    }

    /** @param array<string, mixed> $args */
    abstract public function onSent(CommandSender $sender, string $label, array $args) : void;

    public function execute(CommandSender $sender, string $commandLabel, array $args) : bool{
        if(!$this->testPermission($sender)){
            return false;
        }

        $feedback = new CommandFeedback();
        $this->run($sender, $commandLabel, $args, $feedback);
        $sender->sendCommandFeedback($feedback);

        return true;
    }

    protected function executeArguments(CommandSender $sender, string $label, array $words, CommandFeedback $feedback) : void{
        $this->onSent($sender, $label, $this->read($sender, $words));
    }
}
