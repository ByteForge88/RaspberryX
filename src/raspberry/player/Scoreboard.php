<?php

declare(strict_types=1);

namespace raspberry\player;

use raspberry\entity\Entity;

use raspberry\network\mcpe\NetworkSession;
use raspberry\network\mcpe\protocol\RemoveObjectivePacket;
use raspberry\network\mcpe\protocol\SetDisplayObjectivePacket;
use raspberry\network\mcpe\protocol\SetScorePacket;
use raspberry\network\mcpe\protocol\SetScoreboardIdentityPacket;
use raspberry\network\mcpe\protocol\types\scoreboard\ScoreboardEntry;

use InvalidArgumentException;

use function array_keys;
use function array_values;
use function in_array;
use function is_string;

class Scoreboard{

    public const string SIDEBAR = "sidebar";
    public const string LIST = "list";
    public const string BELOW_NAME = "belowname";

    public const int ASCENDING = 0;
    public const int DESCENDING = 1;

    /** @var array<string, string> display slot => objective */
    private array $displays = [];

    /** @var array<string, array<string, ScoreboardEntry>> objective => holder key => entry */
    private array $objectives = [];

    /** @var array<string, array{int, int|null}> holder key => scoreboard ID and mapped player actor ID */
    private array $holders = [];

    private int $nextId = 0;

    private readonly NetworkSession $session;

    /**
     * @internal
     */
    public function __construct(NetworkSession $session){
        $this->session = $session;
    }

    public function setDisplay(string $slot, string $objective, string $title, int $sortOrder = self::DESCENDING) : void{
        $this->checkSlot($slot);

        if($objective === ""){
            throw new InvalidArgumentException("A scoreboard objective needs a name");
        }

        if($sortOrder !== self::ASCENDING && $sortOrder !== self::DESCENDING){
            throw new InvalidArgumentException("Unknown scoreboard sort order {$sortOrder}");
        }

        $entries = $this->objectives[$objective] ??= [];
        $this->displays[$slot] = $objective;
        $packets = [SetDisplayObjectivePacket::create($slot, $objective, $title, "dummy", $sortOrder)];

        if($entries !== []){
            $packets[] = SetScorePacket::create(array_values($entries));
        }

        $this->session->sendDataPackets($packets);
    }

    public function getDisplay(string $slot) : ?string{
        $this->checkSlot($slot);
        return $this->displays[$slot] ?? null;
    }

    /**
     * Clears one slot and keeps the objective and its scores available for later use.
     */
    public function clearDisplay(string $slot) : void{
        $this->checkSlot($slot);

        if(isset($this->displays[$slot])){
            unset($this->displays[$slot]);
            $this->session->sendDataPacket(SetDisplayObjectivePacket::create($slot, ""));
        }
    }

    public function removeObjective(string $objective) : void{
        if(!isset($this->objectives[$objective])){
            return;
        }

        $entries = $this->objectives[$objective];
        unset($this->objectives[$objective]);

        foreach($this->displays as $slot => $name){
            if($name === $objective){
                unset($this->displays[$slot]);
            }
        }

        $this->session->sendDataPacket(RemoveObjectivePacket::create($objective));

        foreach(array_keys($entries) as $key){
            $this->removeUnusedHolder($key);
        }
    }

    /**
     * A string is a fake player label. Pass a Player to show their score under their name or in the player list.
     */
    public function setScore(string $objective, string|Entity $holder, int $score) : void{
        if(!isset($this->objectives[$objective])){
            throw new InvalidArgumentException("Unknown scoreboard objective '{$objective}'");
        }

        if($score < -0x80000000 || $score > 0x7fffffff){
            throw new InvalidArgumentException("Scoreboard scores must fit in a signed 32-bit integer");
        }

        $key = self::getHolderKey($holder);
        [$id, $lastPlayerId] = $this->holders[$key] ?? [++$this->nextId, null];
        $actorId = $holder instanceof Entity ? $holder->getId() : 0;
        $playerId = $holder instanceof Player ? $actorId : null;
        $type = match(true){
            $holder instanceof Player => ScoreboardEntry::PLAYER,
            $holder instanceof Entity => ScoreboardEntry::ENTITY,
            default => ScoreboardEntry::FAKE_PLAYER
        };

        $entry = new ScoreboardEntry($type, $id, $objective, $score, $actorId, is_string($holder) ? $holder : "");
        $old = $this->objectives[$objective][$key] ?? null;

        if($old == $entry){
            return;
        }

        $this->holders[$key] = [$id, $playerId];
        $this->objectives[$objective][$key] = $entry;
        $packets = [SetScorePacket::create([$entry])];

        if($playerId !== null && $playerId !== $lastPlayerId){
            $packets[] = SetScoreboardIdentityPacket::create(SetScoreboardIdentityPacket::TYPE_UPDATE, [$id => $playerId]);
        }

        $this->session->sendDataPackets($packets);
    }

    public function getScore(string $objective, string|Entity $holder) : ?int{
        return ($this->objectives[$objective][self::getHolderKey($holder)] ?? null)?->score;
    }

    public function removeScore(string $objective, string|Entity $holder) : void{
        $key = self::getHolderKey($holder);
        $entry = $this->objectives[$objective][$key] ?? null;

        if($entry === null){
            return;
        }

        unset($this->objectives[$objective][$key]);
        $this->session->sendDataPacket(SetScorePacket::create([new ScoreboardEntry(ScoreboardEntry::REMOVE, $entry->id, $objective)]));
        $this->removeUnusedHolder($key);
    }

    private function removeUnusedHolder(string $key) : void{
        foreach($this->objectives as $entries){
            if(isset($entries[$key])){
                return;
            }
        }

        [$id, $playerId] = $this->holders[$key];
        unset($this->holders[$key]);

        if($playerId !== null){
            $this->session->sendDataPacket(SetScoreboardIdentityPacket::create(SetScoreboardIdentityPacket::TYPE_REMOVE, [$id => null]));
        }
    }

    private function checkSlot(string $slot) : void{
        if(!in_array($slot, [self::SIDEBAR, self::LIST, self::BELOW_NAME], true)){
            throw new InvalidArgumentException("Unknown scoreboard slot '{$slot}'");
        }
    }

    private static function getHolderKey(string|Entity $holder) : string{
        return match(true){
            $holder instanceof Player => "player:" . $holder->getUuid()->toString(),
            $holder instanceof Entity => "entity:" . $holder->getId(),
            default => "name:" . $holder
        };
    }
}