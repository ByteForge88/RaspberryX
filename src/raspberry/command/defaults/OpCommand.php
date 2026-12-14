<?php

declare(strict_types=1);

namespace raspberry\command\defaults;

use raspberry\command\CommandBuilder;
use raspberry\command\CommandException;
use raspberry\command\CommandSender;
use raspberry\command\ConsoleCommandSender;
use raspberry\command\ParameterBuilder;

use raspberry\command\argument\StringArgument;

use raspberry\player\AccessControl;

use raspberry\Server;

use raspberry\utils\TextFormat;

class OpCommand extends CommandBuilder{

    protected function configure() : void{
        $this->setName("op");
        $this->setDescription("commands.op.description");
        $this->setPermission("raspberry.command.op");

        $builder = new ParameterBuilder(0);
        $builder->addArgument(0, new StringArgument("name"));
        $this->addParameterBuilder($builder);
    }

    public function onSent(CommandSender $sender, string $label, array $args) : void{
        $server = Server::getInstance();
        $operators = $server->getOperatorList();
        $name = AccessControl::normalizeName($args["name"]) ?? throw CommandException::text($this->text("command.access.invalidName"));
        $player = $server->getSessionByExactName($name)?->getPlayer();
        $xuid = $server->getKnownPlayerXuid($name) ?? $operators->getXuidByName($name);

        if($operators->isPending($name) || ($xuid !== null && $operators->isOperator($xuid))){
            $this->failure($this->text("commands.op.failed", [$name]));
            return;
        }

        if($xuid === null || $xuid === ""){
            $operators->addPending($name);
            $this->success($this->text("command.op.pending", ["target" => $name]));
            return;
        }

        if($player !== null){
            $player->setOp(true);
            $player->sendTranslation(TextFormat::GRAY . "%commands.op.message");
            $name = $player->getName();
        }else{
            $operators->add($xuid, $name);
        }

        $fromConsole = $sender instanceof ConsoleCommandSender;
        $source = $fromConsole ? "CONSOLE" : $sender->getName();
        $consoleMessage = "[" . $source . ": " . $this->text("command.op.granted", ["target" => $name]) . "]";
        $message = $this->text("commands.op.success", [$name]);

        $this->success($fromConsole ? $consoleMessage : $message);
        $this->setOperatorAnnouncement($consoleMessage, TextFormat::GRAY . TextFormat::ITALIC . "[{$source}: {$message}]");
    }
}