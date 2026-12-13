<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use InvalidArgumentException;
use UnexpectedValueException;

use function count;
use function hash;
use function strlen;
use function unpack;

final readonly class WorldClock{

    public const string OVERWORLD = "minecraft:overworld";

    public string $name;
    public WorldClockState $state;

    /**
     * @var list<WorldClockMarker>
     */
    public array $markers;

    /**
     * @param list<WorldClockMarker> $markers
     */
    public function __construct(string $name, WorldClockState $state, array $markers = []){
        if(strlen($name) > 128 || count($markers) > 256){
            throw new InvalidArgumentException("Invalid world clock name or marker count");
        }

        $this->name = $name;
        $this->state = $state;
        $this->markers = $markers;
    }

    public static function idForName(string $name) : int{
        return unpack("J", hash("fnv164", $name, true))[1];
    }

    public static function overworld(WorldClockState $state) : self{
        $markers = [];

        foreach(["sunrise" => 23000, "night" => 13000, "noon" => 6000, "midnight" => 18000, "day" => 1000, "sunset" => 12000] as $name => $time){
            $name = "minecraft:" . $name;
            $markers[] = new WorldClockMarker(self::idForName($name), $name, $time, 24000);
        }

        return new self(self::OVERWORLD, $state, $markers);
    }

    public function write(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarLong($this->state->clockId);
        $writer->writeString($this->name, 128);
        $writer->writeVarInt($this->state->time);
        $writer->writeBool($this->state->paused);
        $writer->writeUnsignedVarInt(count($this->markers));

        foreach($this->markers as $marker){
            $marker->write($writer);
        }
    }

    public static function read(BinaryReader $reader) : self{
        $clockId = $reader->readUnsignedVarLong();
        $name = $reader->readString(128);
        $state = new WorldClockState($clockId, $reader->readVarInt(), $reader->readBool());
        $count = $reader->readUnsignedVarInt();

        if($count > 256){
            throw new UnexpectedValueException("Too many world clock markers");
        }

        $markers = [];

        for($i = 0; $i < $count; ++$i){
            $markers[] = WorldClockMarker::read($reader);
        }

        return new self($name, $state, $markers);
    }
}