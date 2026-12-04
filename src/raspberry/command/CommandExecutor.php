<?php

declare(strict_types=1);

namespace raspberry\command;

interface CommandExecutor{

    /** @param list<string> $args */
    public function onCommand(CommandSender $sender, Command $command, string $label, array $args) : bool;
}
