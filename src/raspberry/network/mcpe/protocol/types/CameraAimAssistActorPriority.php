<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

use InvalidArgumentException;

final readonly class CameraAimAssistActorPriority{

    public int $presetIndex;
    public int $categoryIndex;
    public int $actorIndex;
    public int $priority;

    public function __construct(int $presetIndex, int $categoryIndex, int $actorIndex, int $priority){
        foreach([$presetIndex, $categoryIndex, $actorIndex, $priority] as $value){
            if($value < -0x80000000 || $value > 0x7fffffff){
                throw new InvalidArgumentException("Aim-assist actor priority fields must be signed 32-bit integers");
            }
        }

        $this->presetIndex = $presetIndex;
        $this->categoryIndex = $categoryIndex;
        $this->actorIndex = $actorIndex;
        $this->priority = $priority;
    }
}