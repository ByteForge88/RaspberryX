<?php

declare(strict_types=1);

namespace raspberry\command\defaults;

use raspberry\command\CommandBuilder;
use raspberry\command\CommandEnum;
use raspberry\command\CommandException;
use raspberry\command\CommandSender;
use raspberry\command\ParameterBuilder;

use raspberry\command\argument\EnumArgument;
use raspberry\command\argument\StringArgument;

use raspberry\player\AccessControl;

use raspberry\Server;

use function implode;

class WhitelistCommand extends CommandBuilder{

    protected function configure() : void{
        $this->setName("whitelist");
        $this->setDescription($this->text("command.access.description.whitelist"));
        $this->setPermissions([
            "raspberry.command.whitelist.add",
            "raspberry.command.whitelist.disable",
            "raspberry.command.whitelist.enable",
            "raspberry.command.whitelist.list",
            "raspberry.command.whitelist.reload",
            "raspberry.command.whitelist.remove"
        ]);
        $this->setAliases(["allowlist"]);

        $builder = new ParameterBuilder(0);
        $builder->addArgument(0, new EnumArgument("action", new CommandEnum("AllowlistAction", ["on", "off", "list", "reload"])));
        $this->addParameterBuilder($builder);

        $change = new ParameterBuilder(1);
        $change->addArgument(0, new EnumArgument("action", new CommandEnum("AllowlistChange", ["add", "remove"])));
        $change->addArgument(1, new StringArgument("name", suggestions: Server::getInstance()->getPlayerNameSuggestions()));
        $this->addParameterBuilder($change);
    }

    public function onSent(CommandSender $sender, string $label, array $args) : void{
        $server = Server::getInstance();
        $access = $server->getAccessControl();
        $action = $args["action"];
        $permission = match($action){
            "on" => "enable",
            "off" => "disable",
            default => $action
        };

        if(!$sender->hasPermission("raspberry.command.whitelist." . $permission)){
            throw new CommandException("commands.generic.error.permissions", [$label]);
        }

        switch($action){
            case "on":
            case "off":
                $access->setEnabled($action === "on");
                $this->success($this->text("command.access." . $action));
                return;
            case "reload":
                $access->reload();
                $server->disconnectBannedPlayers();
                $this->success($this->text("command.access.reloaded"));
                return;
            case "list":
                $names = $access->getNames(AccessControl::ALLOWLIST);
                $this->success($names === [] ? $this->text("command.access.empty") : implode(", ", $names));
                return;
        }

        $name = AccessControl::normalizeName($args["name"]) ?? throw new CommandException("command.access.invalidName");
        $xuid = $server->getKnownPlayerXuid($name);

        if($action === "add"){
            $access->add(AccessControl::ALLOWLIST, $name, $xuid);
            $this->success($this->text("command.access.added", ["target" => $name]));
            return;
        }

        if(!$access->remove(AccessControl::ALLOWLIST, $name, $xuid)){
            $this->failure($this->text("command.access.missing", ["target" => $name]));
            return;
        }

        $this->success($this->text("command.access.removed", ["target" => $name]));
    }
}
