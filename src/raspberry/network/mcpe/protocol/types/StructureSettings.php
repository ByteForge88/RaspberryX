<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

use raspberry\math\Vector3;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

final readonly class StructureSettings{

    public string $paletteName;
    public bool $ignoreEntities;
    public bool $ignoreBlocks;
    public bool $allowNonTickingChunks;

    /**
     * @var array{int, int, int}
     */
    public array $size;

    /**
     * @var array{int, int, int}
     */
    public array $offset;

    public int $lastEditingPlayerId;
    public int $rotation;
    public int $mirror;
    public int $animationMode;
    public float $animationSeconds;
    public float $integrity;
    public int $seed;
    public Vector3 $pivot;

    /**
     * @param array{int, int, int} $size
     * @param array{int, int, int} $offset
     */
    public function __construct(
        string $paletteName = "default",
        bool $ignoreEntities = false,
        bool $ignoreBlocks = false,
        bool $allowNonTickingChunks = false,
        array $size = [0, 0, 0],
        array $offset = [0, 0, 0],
        int $lastEditingPlayerId = 0,
        int $rotation = 0,
        int $mirror = 0,
        int $animationMode = 0,
        float $animationSeconds = 0.0,
        float $integrity = 1.0,
        int $seed = 0,
        ?Vector3 $pivot = null
    ){
        $this->paletteName = $paletteName;
        $this->ignoreEntities = $ignoreEntities;
        $this->ignoreBlocks = $ignoreBlocks;
        $this->allowNonTickingChunks = $allowNonTickingChunks;
        $this->size = $size;
        $this->offset = $offset;
        $this->lastEditingPlayerId = $lastEditingPlayerId;
        $this->rotation = $rotation;
        $this->mirror = $mirror;
        $this->animationMode = $animationMode;
        $this->animationSeconds = $animationSeconds;
        $this->integrity = $integrity;
        $this->seed = $seed;
        $this->pivot = $pivot ?? Vector3::zero();
    }

    public static function read(BinaryReader $reader) : self{
        return new self(
            $reader->readString(256),
            $reader->readBool(),
            $reader->readBool(),
            $reader->readBool(),
            [$reader->readVarInt(), $reader->readVarInt(), $reader->readVarInt()],
            [$reader->readVarInt(), $reader->readVarInt(), $reader->readVarInt()],
            $reader->readVarLong(),
            $reader->readByte(),
            $reader->readByte(),
            $reader->readByte(),
            $reader->readFloat(),
            $reader->readFloat(),
            $reader->readUnsignedInt(),
            new Vector3($reader->readFloat(), $reader->readFloat(), $reader->readFloat())
        );
    }

    public function write(BinaryWriter $writer) : void{
        $writer->writeString($this->paletteName, 256);
        $writer->writeBool($this->ignoreEntities);
        $writer->writeBool($this->ignoreBlocks);
        $writer->writeBool($this->allowNonTickingChunks);

        foreach([$this->size, $this->offset] as [$x, $y, $z]){
            $writer->writeVarInt($x);
            $writer->writeVarInt($y);
            $writer->writeVarInt($z);
        }

        $writer->writeVarLong($this->lastEditingPlayerId);
        $writer->writeByte($this->rotation);
        $writer->writeByte($this->mirror);
        $writer->writeByte($this->animationMode);
        $writer->writeFloat($this->animationSeconds);
        $writer->writeFloat($this->integrity);
        $writer->writeUnsignedInt($this->seed);
        $writer->writeFloat($this->pivot->x);
        $writer->writeFloat($this->pivot->y);
        $writer->writeFloat($this->pivot->z);
    }
}