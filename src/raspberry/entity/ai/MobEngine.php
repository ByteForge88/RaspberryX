<?php

declare(strict_types=1);

namespace raspberry\entity\ai;

use raspberry\entity\Mob;
use raspberry\entity\Entity;
use raspberry\entity\effect\Effect;

use raspberry\math\Vector3;

use raspberry\native\Native;

use raspberry\player\GameMode;
use raspberry\player\Player;

use raspberry\world\Chunk;
use raspberry\world\World;

use FFI;

use function array_values;
use function count;
use function mt_rand;
use function pack;
use function strlen;
use function unpack;

class MobEngine{

    private const int COMMAND_ADD = 1;
    private const int COMMAND_REMOVE = 2;
    private const int COMMAND_UPDATE = 3;
    private const int COMMAND_TELEPORT = 4;
    private const int COMMAND_MOTION = 5;
    private const int COMMAND_HURT = 6;
    private const int COMMAND_PLAYERS = 7;
    private const int COMMAND_TICKING = 8;
    private const int COMMAND_DAYLIGHT = 9;
    private const int COMMAND_LEASHES = 10;
    private const int COMMAND_RIDERS = 11;
    private const int COMMAND_MELEE_KNOCKBACK = 12;

    private const string MELEE_KNOCKBACK_SUPPORTED = "\x01";

    private const int PLAYER_SPECTATOR = 1;
    private const int PLAYER_NO_TARGET = 2;
    private const int PLAYER_SNEAKING = 4;
    private const int PLAYER_INVISIBLE = 8;

    private const int MOVE_SIZE = 48;
    private const int EVENT_SIZE = 36;

    private FFI $ffi;

    private World $world;

    private int $handle;

    /** @var array<int, Mob> */
    private array $mobs = [];

    /** @var array<int, Mob> */
    private array $added = [];

    /** @var array<int, true> */
    private array $removed = [];

    /** @var array<int, Mob> */
    private array $updated = [];

    /** @var array<int, Mob> */
    private array $leashed = [];

    /** @var array<int, array{Player, float}> */
    private array $riders = [];

    private bool $sentRiders = false;

    private bool $supportsMeleeKnockback = false;

    private string $commands = "";

    private bool $ticking = false;

    private bool $closed = false;

    public function __construct(World $world){
        $this->ffi = Native::get();
        $this->world = $world;
        $this->handle = $this->ffi->rx_mobs_new(mt_rand());
    }

    public function close() : void{
        if(!$this->closed){
            $this->closed = true;
            $this->ffi->rx_mobs_free($this->handle);
        }
    }

    public function setChunk(int $chunkX, int $chunkZ, ?Chunk $chunk) : void{
        $this->ffi->rx_mobs_chunk($this->handle, $chunkX, $chunkZ, $chunk?->getHandle() ?? 0);
    }

    public function add(Mob $mob) : void{
        $this->mobs[$mob->getId()] = $mob;
        $this->added[$mob->getId()] = $mob;
        $this->updateLeash($mob);
    }

    public function remove(Mob $mob) : void{
        $id = $mob->getId();

        if(!isset($this->mobs[$id])){
            return;
        }

        if(!isset($this->added[$id])){
            $this->removed[$id] = true;
        }

        unset($this->mobs[$id], $this->added[$id], $this->updated[$id], $this->leashed[$id], $this->riders[$id]);
    }

    public function updateLeash(Mob $mob) : void{
        $id = $mob->getId();

        if(isset($this->mobs[$id]) && $mob->getLeashHolder() !== null){
            $this->leashed[$id] = $mob;
        }else{
            unset($this->leashed[$id]);
        }
    }

    /**
     * The mob's size, speed or flags changed.
     */
    public function update(Mob $mob) : void{
        if(isset($this->mobs[$mob->getId()])){
            $this->updated[$mob->getId()] = $mob;
        }
    }

    public function teleport(Mob $mob) : void{
        if(isset($this->mobs[$mob->getId()]) && !isset($this->added[$mob->getId()])){
            $position = $mob->getPosition();
            $this->commands .= pack("CPeeeg", self::COMMAND_TELEPORT, $mob->getId(), $position->x, $position->y, $position->z, $mob->getYaw());
        }
    }

    public function setMotion(Mob $mob, Vector3 $motion) : void{
        if(isset($this->mobs[$mob->getId()])){
            $this->commands .= pack("CPggg", self::COMMAND_MOTION, $mob->getId(), $motion->x, $motion->y, $motion->z);
        }
    }

    public function queueMeleeKnockback(Mob $mob, float $x, float $z, float $boost, float $scale) : bool{
        if(!$this->supportsMeleeKnockback || !isset($this->mobs[$mob->getId()])){
            return false;
        }

        $this->commands .= pack("CPgggg", self::COMMAND_MELEE_KNOCKBACK, $mob->getId(), $x, $z, $boost, $scale);
        return true;
    }

    public function setRider(Mob $mob, ?Player $rider, float $speed) : void{
        $id = $mob->getId();

        if($rider !== null && isset($this->mobs[$id])){
            $this->riders[$id] = [$rider, $speed];
        }else{
            unset($this->riders[$id]);
        }
    }

    public function setTickingChunks(array $chunks) : void{
        $this->commands .= pack("CV", self::COMMAND_TICKING, count($chunks));

        foreach($chunks as [$chunkX, $chunkZ]){
            $this->commands .= pack("VV", $chunkX, $chunkZ);
        }
    }

    /**
     * The mob was hurt, by $attacker when something hit it.
     */
    public function hurt(Mob $mob, ?Entity $attacker = null) : void{
        if(isset($this->mobs[$mob->getId()])){
            $this->commands .= pack("CPP", self::COMMAND_HURT, $mob->getId(), $attacker?->getId() ?? 0);
        }
    }

    public function tick() : void{
        if($this->closed || $this->ticking || ($this->mobs === [] && $this->removed === [] && $this->commands === "")){
            return;
        }

        $input = "";

        foreach($this->added as $mob){
            $position = $mob->getPosition();
            $behaviors = array_values($mob->getBehaviors());

            $input .= pack("CPVeeeggggVC", self::COMMAND_ADD, $mob->getId(), $mob->getKind(), $position->x, $position->y, $position->z, $mob->getYaw(), $mob->getWidth(), $mob->getHeight(), $mob->getMovementSpeed(), $mob->getEngineFlags(), count($behaviors));

            foreach($behaviors as $behavior){
                $input .= $behavior->encode();
            }
        }
        $input .= $this->commands;

        foreach($this->removed as $id => $_){
            // An add after dismount already replaces the previous worker state.
            if(!isset($this->added[$id])){
                $input .= pack("CP", self::COMMAND_REMOVE, $id);
            }
        }

        foreach($this->updated as $id => $mob){
            if(!isset($this->added[$id])){
                $input .= pack("CPgggV", self::COMMAND_UPDATE, $id, $mob->getWidth(), $mob->getHeight(), $mob->getMovementSpeed(), $mob->getEngineFlags());
            }
        }

        $players = "";
        $playerCount = 0;

        foreach($this->world->getPlayers() as $player){
            if(!$player->isSpawned() || $player->isDead()){
                continue;
            }

            $position = $player->getPosition();
            $flags = match($player->getGameMode()){
                GameMode::SPECTATOR => self::PLAYER_SPECTATOR | self::PLAYER_NO_TARGET,
                GameMode::CREATIVE => self::PLAYER_NO_TARGET,
                default => 0
            };

            if($player->isSneaking()){
                $flags |= self::PLAYER_SNEAKING;
            }

            if($player->getEffects()->has(Effect::INVISIBILITY)){
                $flags |= self::PLAYER_INVISIBLE;
            }

            $players .= pack("PeeegVP", $player->getId(), $position->x, $position->y, $position->z, $player->getEyeHeight(), $flags, TemptItems::mask($player->getInventory()->getItemInHand()->getId()));
            ++$playerCount;
        }

        $input .= pack("CV", self::COMMAND_PLAYERS, $playerCount) . $players;
        $input .= pack("CC", self::COMMAND_DAYLIGHT, $this->world->getDimension()->hasSkyLight() && $this->world->isDaytime() ? 1 : 0);
        $input .= pack("CV", self::COMMAND_LEASHES, count($this->leashed));

        foreach($this->leashed as $id => $mob){
            $holder = $mob->getLeashHolder()->getPosition();
            $input .= pack("Peee", $id, $holder->x, $holder->y, $holder->z);
        }

        if($this->sentRiders || $this->riders !== []){
            $input .= pack("CV", self::COMMAND_RIDERS, count($this->riders));

            foreach($this->riders as $id => [$rider, $speed]){
                $input .= pack("PPgg", $id, $rider->getId(), $rider->getYaw(), $speed);
            }
        }

        $work = $this->ffi->rx_mobs_tick($this->handle, $input, strlen($input));

        if($work === 0){
            return;
        }

        $this->added = [];
        $this->removed = [];
        $this->updated = [];
        $this->commands = "";
        $this->sentRiders = $this->riders !== [];
        $this->ticking = true;

        Native::await($work, function(string $result) : void{
            $this->ticking = false;

            if(!$this->closed){
                $this->handleResult($result);
            }
        });
    }

    private function handleResult(string $result) : void{
        $offset = 4;

        for($left = unpack("V", $result)[1]; $left > 0; --$left, $offset += self::MOVE_SIZE){
            $move = unpack("Pid/ex/ey/ez/gyaw/ghead/gpitch/Vstate", $result, $offset);

            if(!isset($this->added[$move["id"]])){
                ($this->mobs[$move["id"]] ?? null)?->onEngineMove($move["x"], $move["y"], $move["z"], $move["yaw"], $move["head"], $move["pitch"], $move["state"]);
            }
        }

        $left = unpack("V", $result, $offset)[1];

        for($offset += 4; $left > 0; --$left, $offset += self::EVENT_SIZE){
            $event = unpack("Pid/Vkind/gvalue/lx/ly/lz/Pother", $result, $offset);
            $mob = $this->mobs[$event["id"]] ?? null;

            if($mob !== null && $mob->isAlive() && !isset($this->added[$event["id"]])){
                $mob->onEngineEvent($event["kind"], $event["value"], $event["x"], $event["y"], $event["z"], $event["other"]);
            }
        }

        $unknown = unpack("V", $result, $offset)[1];
        $this->supportsMeleeKnockback = ($result[$offset + 4 + $unknown * 4] ?? null) === self::MELEE_KNOCKBACK_SUPPORTED;

        if($unknown > 0){
            MobBlocks::teach(array_values(unpack("V{$unknown}", $result, $offset + 4)));
        }
    }

    public function getMob(int $id) : ?Mob{
        return $this->mobs[$id] ?? null;
    }
}