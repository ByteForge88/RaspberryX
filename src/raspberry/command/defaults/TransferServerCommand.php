<?php

declare(strict_types=1);

namespace raspberry\command\defaults;

use raspberry\command\CommandBuilder;
use raspberry\command\CommandException;
use raspberry\command\CommandSender;
use raspberry\command\ParameterBuilder;

use raspberry\command\argument\IntArgument;
use raspberry\command\argument\StringArgument;

use raspberry\network\mcpe\protocol\TransferPacket;

use raspberry\player\AccessControl;
use raspberry\player\Player;

use function preg_match;

class TransferServerCommand extends CommandBuilder{

    protected function configure() : void{
        $this->setName("transferserver");
        $this->setDescription($this->text("command.manage.description.transferserver"));
        $this->setPermission("raspberry.command.transferserver");

        $builder = new ParameterBuilder(0);
        $builder->addArgument(0, new StringArgument("address"));
        $builder->addArgument(1, new IntArgument("port", true));
        $this->addParameterBuilder($builder);
    }

    public function onSent(CommandSender $sender, string $label, array $args) : void{
        if(!$sender instanceof Player){
            throw new CommandException("command.manage.transfer.player");
        }

        $address = $args["address"];
        $port = $args["port"] ?? 19132;

        if($port < 1 || $port > 65535 || (AccessControl::normalizeIp($address) === null &&
            preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.?$/iD', $address) !== 1)){
            throw new CommandException("command.manage.transfer.invalid");
        }

        $sender->getNetworkSession()->sendDataPacket(TransferPacket::create($address, $port));
    }
}
