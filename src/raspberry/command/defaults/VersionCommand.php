<?php

declare(strict_types=1);

namespace raspberry\command\defaults;

use raspberry\command\CommandBuilder;
use raspberry\command\CommandSender;

use raspberry\network\mcpe\protocol\ProtocolInfo;

use raspberry\utils\TextFormat;

use raspberry\ServerInfo;

class VersionCommand extends CommandBuilder{

    protected function configure() : void{
        $this->setName("version");
        $this->setDescription($this->text("command.version.description"));
        $this->setPermission("raspberry.command.version");
        $this->setAliases(["ver", "about"]);
    }

    public function onSent(CommandSender $sender, string $label, array $args) : void{
        $heading = TextFormat::RED . TextFormat::BOLD . ServerInfo::NAME . TextFormat::RESET . " " . ServerInfo::VERSION;
        $minecraft = $this->text("command.version.info", [
            "minecraft" => ProtocolInfo::MINECRAFT_VERSION_NETWORK,
            "protocol" => ProtocolInfo::CURRENT_PROTOCOL
        ]);
        $api = $this->text("command.version.api", ["api" => ServerInfo::PLUGIN_API]);

        $this->success($heading . "\n" . TextFormat::GRAY . $minecraft . "\n" . $api . TextFormat::RESET);
    }
}