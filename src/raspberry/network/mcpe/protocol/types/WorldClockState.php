<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use InvalidArgumentException;

final readonly class WorldClockState{

    public int $clockId;
    public int $time;
    public bool $paused;

    public function __construct(int $clockId, int $time, bool $paused = false){
        if($time < -0x80000000 || $time > 0x7fffffff){
            throw new InvalidArgumentException("World clock time must be a signed 32-bit integer");
        }

        $this->clockId = $clockId;
        $this->time = $time;
        $this->paused = $paused;
    }

    public function write(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarLong($this->clockId);
        $writer->writeVarInt($this->time);
        $writer->writeBool($this->paused);
    }

    public static function read(BinaryReader $reader) : self{
        return new self($reader->readUnsignedVarLong(), $reader->readVarInt(), $reader->readBool());
    }
}