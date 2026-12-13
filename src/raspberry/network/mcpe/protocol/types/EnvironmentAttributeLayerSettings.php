<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

use raspberry\network\encoding\BinaryWriter;

use InvalidArgumentException;

use function is_finite;

final readonly class EnvironmentAttributeLayerSettings{

    public int $priority;
    public float $weight;
    public bool $enabled;
    public bool $transitionsPaused;

    public function __construct(int $priority = 0, float $weight = 1.0, bool $enabled = true, bool $transitionsPaused = false){
        if($priority < -0x80000000 || $priority > 0x7fffffff || !is_finite($weight) || $weight < 0.0 || $weight > 1.0){
            throw new InvalidArgumentException("Invalid environment attribute layer priority or weight");
        }

        $this->priority = $priority;
        $this->weight = $weight;
        $this->enabled = $enabled;
        $this->transitionsPaused = $transitionsPaused;
    }

    public function write(BinaryWriter $writer) : void{
        $writer->writeInt($this->priority);
        $writer->writeFloat($this->weight);
        $writer->writeBool($this->enabled);
        $writer->writeBool($this->transitionsPaused);
    }
}