<?php

declare(strict_types=1);

namespace raspberry\entity;

use raspberry\nbt\tag\CompoundTag;

use InvalidArgumentException;

use function preg_match;
use function strlen;

final readonly class ActorIdentifier{

    public string $id;

    public int $runtimeId;

    public string $baseId;

    public bool $hasSpawnEgg;

    public bool $summonable;

    public function __construct(string $id, int $runtimeId, string $baseId = "", bool $hasSpawnEgg = false, bool $summonable = false){
        if(strlen($id) > 128 || strlen($baseId) > 128 || preg_match('~\A[a-z0-9_.-]+:[a-z0-9_./-]+\z~', $id) !== 1 ||
            $runtimeId < 1 || $runtimeId > 0x7fffffff){
            throw new InvalidArgumentException("Invalid actor identifier or runtime ID");
        }

        $this->id = $id;
        $this->runtimeId = $runtimeId;
        $this->baseId = $baseId;
        $this->hasSpawnEgg = $hasSpawnEgg;
        $this->summonable = $summonable;
    }

    public function toNbt() : CompoundTag{
        return (new CompoundTag())
            ->setString("bid", $this->baseId)
            ->setByte("hasspawnegg", (int) $this->hasSpawnEgg)
            ->setString("id", $this->id)
            ->setInt("rid", $this->runtimeId)
            ->setByte("summonable", (int) $this->summonable);
    }
}