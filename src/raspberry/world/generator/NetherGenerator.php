<?php

declare(strict_types=1);

namespace raspberry\world\generator;

use raspberry\block\BlockStateRegistry;

use raspberry\math\Vector3;

use raspberry\native\Native;

use raspberry\world\Chunk;

use Closure;
use UnexpectedValueException;

use function strlen;
use function unpack;
use function usleep;

class NetherGenerator implements AsyncGenerator{

    private const int WAIT_MICROSECONDS = 200;

    private ?Vector3 $spawn = null;

    private readonly BlockStateRegistry $registry;

    private readonly int $seed;

    public function __construct(BlockStateRegistry $registry, int $seed = 0){
        $this->registry = $registry;
        $this->seed = $seed;
    }

    public function getName() : string{
        return GeneratorFactory::NETHER;
    }

    public function getSpawn() : ?Vector3{
        if($this->spawn !== null){
            return $this->spawn;
        }

        [$ids, $count] = NativeBlocks::get($this->registry);
        $id = Native::get()->rx_nether_spawn($this->seed, $ids, $count);

        if($id === 0){
            throw new UnexpectedValueException("The native library would not look for a Nether spawn");
        }

        $result = null;
        Native::await($id, function(string $data) use (&$result) : void{
            $result = $data;
        });

        while($result === null){
            if(Native::poll() === 0){
                usleep(self::WAIT_MICROSECONDS);
            }
        }

        if(strlen($result) !== 12){
            throw new UnexpectedValueException("The native library could not find a Nether spawn");
        }

        $values = unpack("l3", $result);
        return $this->spawn = new Vector3($values[1] + 0.5, (float) $values[2], $values[3] + 0.5);
    }

    public function generateChunk(Chunk $chunk) : void{
        $done = false;
        $this->generateChunkLater($chunk, function() use (&$done) : void{
            $done = true;
        });

        while(!$done){
            if(Native::poll() === 0){
                usleep(self::WAIT_MICROSECONDS);
            }
        }
    }

    public function generateChunkLater(Chunk $chunk, Closure $onDone) : void{
        $ffi = Native::get();
        [$ids, $count] = NativeBlocks::get($this->registry);
        $id = $ffi->rx_nether_chunk($this->seed, $chunk->getX(), $chunk->getZ(), $ids, $count);

        if($id === 0){
            throw new UnexpectedValueException("The native library would not make chunk {$chunk->getX()}, {$chunk->getZ()}");
        }

        Native::await($id, function(string $data) use ($ffi, $chunk, $onDone) : void{
            if(strlen($data) !== 8){
                $onDone();
                throw new UnexpectedValueException("The native library failed to make chunk {$chunk->getX()}, {$chunk->getZ()}");
            }

            $handle = unpack("P", $data)[1];
            $ffi->rx_chunk_copy($handle, $chunk->getHandle());
            $ffi->rx_chunk_free($handle);
            $onDone();
        });
    }
}