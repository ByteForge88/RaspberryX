<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use InvalidArgumentException;

use function strlen;

final readonly class WorldClockMarker{

    public int $id;
    public string $name;
    public int $time;
    public ?int $period;

    public function __construct(int $id, string $name, int $time, ?int $period = null){
        if(strlen($name) > 128 || $time < -0x80000000 || $time > 0x7fffffff ||
            ($period !== null && ($period < -0x80000000 || $period > 0x7fffffff))){
            throw new InvalidArgumentException("Invalid world clock marker");
        }

        $this->id = $id;
        $this->name = $name;
        $this->time = $time;
        $this->period = $period;
    }

    public function write(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarLong($this->id);
        $writer->writeString($this->name, 128);
        $writer->writeVarInt($this->time);
        $writer->writeBool($this->period !== null);

        if($this->period !== null){
            $writer->writeInt($this->period);
        }
    }

    public static function read(BinaryReader $reader) : self{
        return new self($reader->readUnsignedVarLong(), $reader->readString(128), $reader->readVarInt(), $reader->readBool() ? $reader->readInt() : null);
    }
}