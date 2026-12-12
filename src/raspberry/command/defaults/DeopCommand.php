<?php

declare(strict_types=1);

namespace raspberry\command\defaults;

use raspberry\command\CommandBuilder;
use raspberry\command\CommandException;
use raspberry\command\CommandSender;
use raspberry\command\ParameterBuilder;

use raspberry\command\argument\StringArgument;

use raspberry\player\AccessControl;

use raspberry\Server;

class DeopCommand extends CommandBuilder{

    protected function configure() : void{
        $this->setName("deop");
        $this->setDescription("commands.deop.description");
        $this->setPermission("raspberry.command.deop");

        $builder = new ParameterBuilder(0);
        $builder->addArgument(0, new StringArgument("name"));
        $this->addParameterBuilder($builder);
    }

    public function onSent(CommandSender $sender, string $label, array $args) : void{
        $server = Server::getInstance();
        $operators = $server->getOperatorList();
        $name = AccessControl::normalizeName($args["name"]) ?? throw CommandException::text($this->text("command.access.invalidName"));
        $player = $server->getSessionByExactName($name)?->getPlayer();
        $xuid = $player?->getXuid() ?? $operators->getXuidByName($name) ?? $server->getKnownPlayerXuid($name);
        $pending = $operators->removePending($name);

        if($player !== null && $player->isOp()){
            $player->setOp(false);
            $player->sendTranslation("%commands.deop.message");
            $name = $player->getName();
        }elseif($xuid !== null && $operators->isOperator($xuid)){
            $operators->remove($xuid);
        }elseif(!$pending){
            $this->failure($this->text("commands.deop.failed", [$name]));
            return;
        }

        $this->success($this->text("command.op.revoked", ["target" => $name]));
    }
}