<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

use raspberry\network\encoding\BinaryWriter;

final readonly class SubChunkEntry{

    public int $x;
    public int $y;
    public int $z;
    public SubChunkResult $result;
    public ?string $payload;

    public function __construct(int $x, int $y, int $z, SubChunkResult $result, ?string $payload = null){
        $this->x = $x;
        $this->y = $y;
        $this->z = $z;
        $this->result = $result;
        $this->payload = $payload;
    }

    public function write(BinaryWriter $writer) : void{
        $writer->writeByte($this->x & 0xff);
        $writer->writeByte($this->y & 0xff);
        $writer->writeByte($this->z & 0xff);
        $writer->writeByte($this->result->value);
        $writer->writeBool($this->payload !== null);

        if($this->payload !== null){
            $writer->writeString($this->payload);
        }

        $writer->writeByte(0); // heightmap type: none
        $writer->writeBool(false);
        $writer->writeByte(0); // render heightmap type: none
        $writer->writeBool(false);
        $writer->writeBool(false); // no blob hash
    }
}