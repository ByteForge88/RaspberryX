<?php

declare(strict_types=1);

namespace raspberry\world;

use raspberry\block\BlockIds;
use raspberry\block\BlockState;
use raspberry\block\BlockStateIds;
use raspberry\block\entity\BlockEntity;

use raspberry\nbt\NbtSerializer;
use raspberry\nbt\tag\CompoundTag;

use raspberry\native\Native;

use raspberry\world\biome\BiomeIds;

use Closure;
use FFI;
use InvalidArgumentException;
use LogicException;
use UnexpectedValueException;

use function count;
use function strlen;
use function unpack;

class Chunk{

    public const int WIDTH = 16;

    public const int MIN_Y = -64;
    public const int MAX_Y = 319;

    public const int MIN_SUBCHUNK = self::MIN_Y >> 4; //-4
    public const int MAX_SUBCHUNK = self::MAX_Y >> 4; //19

    public const int MAX_LAYERS = 2;

    public const int DEFAULT_BIOME = BiomeIds::PLAINS;

    private const int NO_SUBCHUNK = -128;

    private FFI $ffi;

    private int $handle;

    private int $x;
    private int $z;

    /** @var array<int, BlockEntity> keyed by blockIndex() */
    private array $blockEntities = [];

    /** @var list<CompoundTag> the mobs that were in the chunk when it was last saved or read */
    private array $savedEntities = [];

    private bool $changed = false;

    /** goes up with every change a player could see, so a chunk being sent knows it is stale */
    private int $revision = 0;

    public function __construct(int $x, int $z, int $biomeId = self::DEFAULT_BIOME){
        self::checkBiome($biomeId);

        $this->ffi = Native::get();
        $this->x = $x;
        $this->z = $z;
        $this->handle = $this->ffi->rx_chunk_new(BlockStateIds::get(self::air()), $biomeId);
    }

    public function __destruct(){
        $this->ffi->rx_chunk_free($this->handle);
    }

    private function __clone(){
        //two objects would free the same native chunk
    }

    public function getX() : int{
        return $this->x;
    }

    public function getZ() : int{
        return $this->z;
    }

    /**
     * @internal
     */
    public function getHandle() : int{
        return $this->handle;
    }

    public function getRevision() : int{
        return $this->revision;
    }

    /**
     * Something players see in the chunk changed outside its blocks, like a block entity's data.
     */
    public function touch() : void{
        ++$this->revision;
    }

    public function getBlock(int $x, int $y, int $z, int $layer = 0) : BlockState{
        self::check($x, $y, $z, $layer);

        return BlockStateIds::fromId($this->ffi->rx_chunk_get_block($this->handle, $x, $y, $z, $layer));
    }

    public function setBlock(int $x, int $y, int $z, BlockState $block, int $layer = 0) : void{
        self::check($x, $y, $z, $layer);

        $this->ffi->rx_chunk_set_block($this->handle, $x, $y, $z, $layer, BlockStateIds::get($block));
        $this->changed = true;
        ++$this->revision;
    }

    /**
     * Changes both layers together so a worker sees the block and its liquid in the same state.
     */
    public function setBlockLayers(int $x, int $y, int $z, BlockState $block, BlockState $secondary) : void{
        self::check($x, $y, $z, 0);

        $this->ffi->rx_chunk_set_block_layers($this->handle, $x, $y, $z, BlockStateIds::get($block), BlockStateIds::get($secondary));
        $this->changed = true;
        ++$this->revision;
    }

    /**
     * Sets every block of the chunk from $minY to $maxY, much quicker than one by one.
     */
    public function fill(int $minY, int $maxY, BlockState $block, int $layer = 0) : void{
        self::check(0, $minY, 0, $layer);
        self::check(0, $maxY, 0, $layer);

        $this->ffi->rx_chunk_fill($this->handle, $minY, $maxY, $layer, BlockStateIds::get($block));
        $this->changed = true;
        ++$this->revision;
    }

    /**
     * The block entity at local X/Z and world Y, if any.
     */
    public function getBlockEntity(int $x, int $y, int $z) : ?BlockEntity{
        return $this->blockEntities[self::blockIndex($x, $y, $z)] ?? null;
    }

    /**
     * Adds a block entity at its own position, which must be in this chunk.
     */
    public function addBlockEntity(BlockEntity $entity) : void{
        if($entity->getX() >> 4 !== $this->x || $entity->getZ() >> 4 !== $this->z){
            throw new InvalidArgumentException("Block entity at {$entity->getX()}, {$entity->getZ()} is not in chunk {$this->x}, {$this->z}");
        }

        $this->blockEntities[self::blockIndex($entity->getX() & 15, $entity->getY(), $entity->getZ() & 15)] = $entity;
        $this->changed = true;
        ++$this->revision;
    }

    public function removeBlockEntity(int $x, int $y, int $z) : void{
        $index = self::blockIndex($x, $y, $z);

        if(isset($this->blockEntities[$index])){
            unset($this->blockEntities[$index]);
            $this->changed = true;
            ++$this->revision;
        }
    }

    /**
     * @return array<int, BlockEntity>
     */
    public function getBlockEntities() : array{
        return $this->blockEntities;
    }

    /**
     * @return list<CompoundTag>
     */
    public function getSavedEntities() : array{
        return $this->savedEntities;
    }

    /**
     * @param list<CompoundTag> $entities
     */
    public function setSavedEntities(array $entities) : void{
        $this->savedEntities = $entities;
    }

    private static function blockIndex(int $x, int $y, int $z) : int{
        return (($y - self::MIN_Y) << 8) | ($z << 4) | $x;
    }

    public function getBiome(int $x, int $y, int $z) : int{
        self::check($x, $y, $z, 0);

        return $this->ffi->rx_chunk_get_biome($this->handle, $x, $y, $z);
    }

    public function setBiome(int $x, int $y, int $z, int $biomeId) : void{
        self::check($x, $y, $z, 0);
        self::checkBiome($biomeId);

        $this->ffi->rx_chunk_set_biome($this->handle, $x, $y, $z, $biomeId);
        $this->changed = true;
        ++$this->revision;
    }

    public function fillBiome(int $biomeId) : void{
        self::checkBiome($biomeId);

        $this->ffi->rx_chunk_fill_biome($this->handle, $biomeId);
        $this->changed = true;
        ++$this->revision;
    }

    /**
     * Where blocks of these states are, looked up on the native side.
     *
     * @param list<int> $stateIds
     *
     * @return list<array{int, int, int}>
     */
    public function findBlocks(array $stateIds) : array{
        $count = count($stateIds);

        if($count === 0){
            return [];
        }

        $states = $this->ffi->new("uint32_t[{$count}]");

        foreach($stateIds as $index => $id){
            $states[$index] = $id;
        }

        $out = $this->ffi->new("char*");
        $length = $this->ffi->new("size_t");

        if($this->ffi->rx_chunk_find($this->handle, $states, $count, FFI::addr($out), FFI::addr($length)) !== 1){
            throw new LogicException("The native chunk is gone");
        }

        $data = Native::take($out, $length->cdata);
        $found = [];

        for($offset = 0, $size = strlen($data); $offset < $size; $offset += 4){
            $block = unpack("Cx/Cz/vy", $data, $offset);
            $found[] = [$block["x"], $block["y"] >= 0x8000 ? $block["y"] - 0x10000 : $block["y"], $block["z"]];
        }

        return $found;
    }

    /**
     * Highest sub-chunk Y that contains blocks, or null when the whole chunk is air.
     */
    public function getHighestNonEmptySubChunk() : ?int{
        $y = $this->ffi->rx_chunk_highest_subchunk($this->handle);

        return $y === self::NO_SUBCHUNK ? null : $y;
    }

    public function isEmpty() : bool{
        return $this->getHighestNonEmptySubChunk() === null;
    }

    /**
     * Whether block entities, blocks or biomes changed since the last save
     */
    public function hasChanged() : bool{
        if($this->changed){
            return true;
        }

        foreach($this->blockEntities as $entity){
            if($entity->isChanged()){
                return true;
            }
        }

        return false;
    }

    public function setChanged(bool $changed = true) : void{
        $this->changed = $changed;

        if(!$changed){
            foreach($this->blockEntities as $entity){
                $entity->setChanged(false);
            }
        }
    }

    /**
     * Drops palette entries no block uses any more.
     */
    public function collectGarbage() : void{
        $this->ffi->rx_chunk_collect_garbage($this->handle);
    }

    /**
     * The blocks and biomes as the native side writes them, for saving. Per sub-chunk from the
     * bottom: a layer count byte, each layer, then the biomes; each of those a u32 palette
     * count, the palette (u32 IDs) and, when there is more than one entry, 4096 u16 offsets.
     */
    public function exportStorage() : string{
        $out = $this->ffi->new("char*");
        $length = $this->ffi->new("size_t");

        if($this->ffi->rx_chunk_export($this->handle, FFI::addr($out), FFI::addr($length)) !== 1){
            throw new LogicException("The native chunk is gone");
        }

        return Native::take($out, $length->cdata);
    }

    /**
     * Replaces the blocks and biomes with what exportStorage() gave. Does not mark the chunk as
     * changed.
     */
    public function importStorage(string $data) : void{
        if($this->ffi->rx_chunk_import($this->handle, $data, strlen($data)) !== 1){
            throw new UnexpectedValueException("The block data is damaged");
        }

        ++$this->revision;
    }

    /**
     * Encodes the chunk for the client on a worker thread: a LevelChunk packet in a batch of
     * its own, compressed from $threshold bytes (negative for not at all). $onDone gets the
     * bytes for the transport, or a cached batch with its blob data, on the main thread.
     *
     * @param Closure(string) : void $onDone
     */
    public function encode(int $threshold, Dimension $dimension, Closure $onDone, bool $cached = false) : void{
        $extra = $this->encodeBlockEntities();

        if($cached){
            $encoder = Native::getChunkCacheEncoder() ?? throw new LogicException("The native library does not support cached chunks");
            $id = $encoder->rx_chunk_encode_cached($this->handle, $this->x, $this->z, $this->revision, $extra, strlen($extra), $threshold, $dimension->value);
        }else{
            $id = $this->ffi->rx_chunk_encode($this->handle, $this->x, $this->z, $this->revision, $extra, strlen($extra), $threshold, $dimension->value);
        }

        if($id === 0){
            throw new LogicException("The native chunk is gone");
        }

        Native::await($id, $onDone);
    }

    /**
     * @param Closure(string) : void $onDone
     */
    public function encodeColumn(int $threshold, Dimension $dimension, Closure $onDone) : void{
        $encoder = Native::getSubChunkEncoder() ?? throw new LogicException("The native library does not support subchunk requests");
        $id = $encoder->rx_chunk_encode_column($this->handle, $this->x, $this->z, $this->revision, $threshold, $dimension->value);

        if($id === 0){
            throw new LogicException("The native chunk is gone");
        }

        Native::await($id, $onDone);
    }

    /**
     * @param Closure(string) : void $onDone
     */
    public function encodeSubChunk(int $sectionY, Closure $onDone) : void{
        $encoder = Native::getSubChunkEncoder() ?? throw new LogicException("The native library does not support subchunk requests");
        $id = $encoder->rx_chunk_encode_subchunk($this->handle, $sectionY);

        if($id === 0){
            throw new LogicException("The native subchunk is unavailable");
        }

        Native::await($id, $onDone);
    }

    public function encodeBlockEntities(?int $sectionY = null) : string{
        $nbt = NbtSerializer::network();
        $extra = "";

        foreach($this->blockEntities as $entity){
            if($sectionY === null || ($entity->getY() >> 4) === $sectionY){
                $extra .= $nbt->write($entity->getSpawnData());
            }
        }

        return $extra;
    }

    private static function check(int $x, int $y, int $z, int $layer) : void{
        if($x < 0 || $x >= self::WIDTH || $z < 0 || $z >= self::WIDTH){
            throw new InvalidArgumentException("Local X and Z must be between 0 and 15, got {$x}, {$z}");
        }

        if($y < self::MIN_Y || $y > self::MAX_Y){
            throw new InvalidArgumentException("Y must be between " . self::MIN_Y . " and " . self::MAX_Y . ", got {$y}");
        }

        if($layer < 0 || $layer >= self::MAX_LAYERS){
            throw new InvalidArgumentException("Block layer must be between 0 and " . (self::MAX_LAYERS - 1) . ", got {$layer}");
        }
    }

    private static function checkBiome(int $biomeId) : void{
        if($biomeId < 0 || $biomeId > 0xffff){
            throw new InvalidArgumentException("Biome ID must be between 0 and 65535, got {$biomeId}");
        }
    }

    /**
     * @internal
     */
    public static function air() : BlockState{
        static $air = null;
        return $air ??= new BlockState(BlockIds::AIR);
    }
}