<?php

declare(strict_types=1);

namespace raspberry\plugin;

use raspberry\command\Command;
use raspberry\command\CommandExecutor as LabeledCommandExecutor;
use raspberry\command\CommandSender;

use function class_alias;

class PluginCommand extends Command implements PluginOwned{

    private CommandExecutor|LabeledCommandExecutor $executor;

    /** @param list<string> $aliases */
    public function __construct(string $name, private PluginBase $plugin, string $description = "", ?string $permission = null, array $aliases = [], string $usage = ""){
        parent::__construct($name, $description, $usage !== "" ? $usage : null, $aliases);
        $this->setPermission($permission);
        $this->executor = $plugin;
    }

    public function getPlugin() : PluginBase{
        return $this->plugin;
    }

    public function getOwningPlugin() : PluginBase{
        return $this->plugin;
    }

    public function getExecutor() : CommandExecutor|LabeledCommandExecutor{
        return $this->executor;
    }

    public function setExecutor(CommandExecutor|LabeledCommandExecutor $executor) : void{
        $this->executor = $executor;
    }

    public function execute(CommandSender $sender, string $commandLabel, array $args) : bool{
        if($this->executor instanceof LabeledCommandExecutor){
            return $this->executor->onCommand($sender, $this, $commandLabel, $args);
        }

        return $this->executor->onCommand($sender, $this, $args);
    }
}

class_alias(PluginCommand::class, "raspberry\\command\\PluginCommand");
