<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types\scoreboard;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

final readonly class ScoreboardEntry{

    public const int REMOVE = 0;
    public const int PLAYER = 1;
    public const int ENTITY = 2;
    public const int FAKE_PLAYER = 3;

    private const array ACTIONS = ["remove", "changeplayer", "changeentity", "changefakeplayer"];

    public int $type;

    public int $id;

    public ?string $objective;

    public int $score;

    public int $actorUniqueId;

    public string $displayName;

    public function __construct(int $type, int $id, ?string $objective, int $score = 0, int $actorUniqueId = 0, string $displayName = ""){
        $this->type = $type;
        $this->id = $id;
        $this->objective = $objective;
        $this->score = $score;
        $this->actorUniqueId = $actorUniqueId;
        $this->displayName = $displayName;
    }

    public function write(BinaryWriter $writer) : void{
        $action = self::ACTIONS[$this->type] ?? throw new UnexpectedValueException("Unknown scoreboard entry type {$this->type}");
        $writer->writeUnsignedVarInt($this->type);
        $writer->writeString($action);
        $writer->writeVarLong($this->id);

        if($this->type === self::REMOVE){
            $writer->writeBool($this->objective !== null);

            if($this->objective !== null){
                $writer->writeString($this->objective);
            }

            return;
        }

        $writer->writeString($this->objective ?? throw new UnexpectedValueException("Scoreboard entries must have an objective"));
        $writer->writeInt($this->score);

        if($this->type === self::FAKE_PLAYER){
            $writer->writeString($this->displayName);
        }else{
            $writer->writeVarLong($this->actorUniqueId);
        }
    }

    public static function read(BinaryReader $reader) : self{
        $type = $reader->readUnsignedVarInt();
        $action = $reader->readString(32);

        if((self::ACTIONS[$type] ?? null) !== $action){
            throw new UnexpectedValueException("Invalid scoreboard entry action {$action} for type {$type}");
        }

        $id = $reader->readVarLong();

        if($type === self::REMOVE){
            return new self($type, $id, $reader->readBool() ? $reader->readString() : null);
        }

        $objective = $reader->readString();
        $score = $reader->readInt();

        return $type === self::FAKE_PLAYER
            ? new self($type, $id, $objective, $score, 0, $reader->readString())
            : new self($type, $id, $objective, $score, $reader->readVarLong());
    }
}