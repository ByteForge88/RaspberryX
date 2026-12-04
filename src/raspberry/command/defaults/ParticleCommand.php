<?php

declare(strict_types=1);

namespace raspberry\command\defaults;

use raspberry\command\CommandBuilder;
use raspberry\command\CommandException;
use raspberry\command\CommandSender;
use raspberry\command\ParameterBuilder;

use raspberry\command\argument\PositionArgument;
use raspberry\command\argument\StringArgument;

use raspberry\network\mcpe\protocol\SpawnParticleEffectPacket;

use raspberry\player\Player;

use raspberry\Server;

use function preg_match;
use function str_contains;

class ParticleCommand extends CommandBuilder{

    protected function configure() : void{
        $this->setName("particle");
        $this->setDescription($this->text("command.manage.description.particle"));
        $this->setPermission("raspberry.command.particle");

        $builder = new ParameterBuilder(0);
        $builder->addArgument(0, new StringArgument("effect"));
        $builder->addArgument(1, new PositionArgument("position"));
        $this->addParameterBuilder($builder);
    }

    public function onSent(CommandSender $sender, string $label, array $args) : void{
        $effect = $args["effect"];

        if(preg_match('~^(?:[a-z0-9_.-]+:)?[a-z0-9_./-]{1,96}$~D', $effect) !== 1){
            throw new CommandException("command.manage.particle.invalid");
        }

        $id = str_contains($effect, ":") ? $effect : "minecraft:" . $effect;
        $position = $args["position"];
        $world = $sender instanceof Player ? $sender->getWorld() : Server::getInstance()->getWorldManager()->getDefaultWorld();
        $packet = SpawnParticleEffectPacket::create($id, $position->x, $position->y, $position->z, $world->getDimension()->value);
        $world->broadcastPacket($position->getFloorX(), $position->getFloorZ(), $packet);

        $this->success($this->text("command.manage.particle.sent", ["effect" => $id]));
    }
}
