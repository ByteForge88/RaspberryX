<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

use raspberry\network\encoding\BinaryWriter;

use InvalidArgumentException;

use function strlen;

final readonly class EnvironmentAttributeTransition{

    public EnvironmentAttributeValue $from;
    public int $totalTicks;
    public int $elapsedTicks;
    public int $easing;
    public string $clockName;
    public ?string $noiseName;
    public int $localTicks;
    public int $noiseAlignment;

    public function __construct(EnvironmentAttributeValue $from, int $totalTicks, int $elapsedTicks = 0, int $easing = 0, string $clockName = WorldClock::OVERWORLD, ?string $noiseName = null, int $localTicks = 0, int $noiseAlignment = 0){
        if($totalTicks < 1 || $totalTicks > 0xffffffff || $elapsedTicks < 0 || $elapsedTicks > $totalTicks ||
            $easing < 0 || $easing > 31 || $clockName === "" || strlen($clockName) > 128 ||
            ($noiseName !== null && ($noiseName === "" || strlen($noiseName) > 128 ||
                $localTicks < 0 || $localTicks > 0xffffffff || $noiseAlignment < 0 || $noiseAlignment > 0xffffffff))){
            throw new InvalidArgumentException("Invalid environment attribute transition");
        }

        $this->from = $from;
        $this->totalTicks = $totalTicks;
        $this->elapsedTicks = $elapsedTicks;
        $this->easing = $easing;
        $this->clockName = $clockName;
        $this->noiseName = $noiseName;
        $this->localTicks = $localTicks;
        $this->noiseAlignment = $noiseAlignment;
    }

    public function write(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarInt($this->totalTicks);
        $writer->writeUnsignedVarInt($this->elapsedTicks);
        $writer->writeVarInt($this->easing);
        $writer->writeString($this->clockName, 128);

        if($this->noiseName !== null){
            $writer->writeUnsignedVarInt($this->localTicks);
            $writer->writeString($this->noiseName, 128);
            $writer->writeByte(0); // minimum local transition end
            $writer->writeUnsignedVarInt($this->noiseAlignment);
        }
    }
}