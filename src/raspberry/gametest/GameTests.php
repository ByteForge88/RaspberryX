<?php

declare(strict_types=1);

namespace raspberry\gametest;

use raspberry\network\mcpe\protocol\GameTestRequestPacket;

use raspberry\player\Player;

use raspberry\plugin\PluginBase;

use Closure;
use InvalidArgumentException;

use function strlen;

final class GameTests{

    /**
     * @var array<string, array{PluginBase, Closure(Player, GameTestRequestPacket, int) : ?string}>
     */
    private array $tests = [];

    /**
     * @param Closure(Player, GameTestRequestPacket, int) : ?string $test
     */
    public function register(PluginBase $plugin, string $name, Closure $test) : void{
        if($name === "" || strlen($name) > GameTestRequestPacket::MAX_NAME_BYTES){
            throw new InvalidArgumentException("Invalid GameTest name");
        }

        $registered = $this->tests[$name] ?? null;

        if($registered !== null && $registered[0]->isEnabled()){
            throw new InvalidArgumentException("GameTest is already registered: {$name}");
        }

        $this->tests[$name] = [$plugin, $test];
    }

    public function unregister(PluginBase $plugin, string $name) : void{
        if(($this->tests[$name][0] ?? null) === $plugin){
            unset($this->tests[$name]);
        }
    }

    /**
     * @internal
     */
    public function createRun(Player $player, GameTestRequestPacket $request) : ?GameTestRun{
        $entry = $this->tests[$request->name] ?? null;

        if($entry === null || !$entry[0]->isEnabled()){
            return null;
        }

        return new GameTestRun($player, $request, $entry[0], $entry[1]);
    }
}