<?php

declare(strict_types=1);

namespace raspberry\gametest;

use raspberry\network\mcpe\protocol\GameTestRequestPacket;
use raspberry\network\mcpe\protocol\GameTestResultsPacket;

use raspberry\player\Player;

use raspberry\plugin\PluginBase;

use raspberry\world\World;

use Closure;
use Throwable;
use UnexpectedValueException;

use function is_string;
use function min;

final class GameTestRun{

    public const int MAX_REPETITIONS = 128;

    private const int MAX_TESTS_PER_TICK = 8;

    private Player $player;
    private World $world;
    private GameTestRequestPacket $request;
    private PluginBase $plugin;

    /**
     * @var Closure(Player, GameTestRequestPacket, int) : ?string
     */
    private Closure $test;

    private int $completed = 0;

    private ?string $firstFailure = null;

    /**
     * @param Closure(Player, GameTestRequestPacket, int) : ?string $test
     */
    public function __construct(Player $player, GameTestRequestPacket $request, PluginBase $plugin, Closure $test){
        $this->player = $player;
        $this->world = $player->getWorld();
        $this->request = clone $request;
        $this->plugin = $plugin;
        $this->test = $test;
    }

    public function tick() : ?GameTestResultsPacket{
        $request = $this->request;
        $limit = min($request->maxTestsPerBatch ?: 1, self::MAX_TESTS_PER_TICK, $request->repetitions - $this->completed);

        for($i = 0; $i < $limit; ++$i){
            if(!$this->plugin->isEnabled() || !$this->player->isOnline() || !$this->player->isOp() ||
                $this->player->getWorld() !== $this->world || !$this->world->isChunkLoaded($request->x >> 4, $request->z >> 4)){
                return new GameTestResultsPacket($request->name, "GameTest cancelled because the requester, plugin or test chunk is unavailable");
            }

            try{
                $error = ($this->test)($this->player, clone $request, ++$this->completed);

                if($error !== null && !is_string($error)){
                    throw new UnexpectedValueException("GameTest must return null or a failure message");
                }
            }catch(Throwable $exception){
                $this->player->getServer()->getLogger()->error("GameTest {$request->name}: {$exception->getMessage()}");
                return new GameTestResultsPacket($request->name, "GameTest stopped because the plugin raised an exception");
            }

            if($error !== null){
                $this->firstFailure ??= $error === "" ? "GameTest failed" : $error;

                if($request->stopOnFailure){
                    return new GameTestResultsPacket($request->name, $this->firstFailure);
                }
            }
        }

        return $this->completed === $request->repetitions ? new GameTestResultsPacket($request->name, $this->firstFailure) : null;
    }
}