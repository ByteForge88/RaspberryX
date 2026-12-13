<?php

declare(strict_types=1);

namespace raspberry\network\mcpe;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\mcpe\protocol\ClientCacheBlobStatusPacket;
use raspberry\network\mcpe\protocol\ClientCacheMissResponsePacket;
use raspberry\network\mcpe\protocol\PacketBatch;

use function count;
use function strlen;

final class ChunkBlobCache{

    private const int MAX_PENDING_BYTES = 4 * 1024 * 1024;
    private const int MAX_RESPONSE_BYTES = 192 * 1024;

    /**
     * @var array<int, string>
     */
    private array $pending = [];
    private int $pendingBytes = 0;

    /**
     * Reads a cached chunk from the worker and reserves its blobs before the batch is sent.
     */
    public function reserve(string $result) : ?string{
        $reader = new BinaryReader($result);
        $batch = $reader->readString(PacketBatch::MAX_BATCH_BYTES);
        $additions = [];
        $bytes = $this->pendingBytes;

        for($i = 0, $count = $reader->readUnsignedVarInt(); $i < $count; ++$i){
            $hash = $reader->readLong();
            $blob = $reader->readString(PacketBatch::MAX_PACKET_BYTES - 32);
            $existing = $this->pending[$hash] ?? $additions[$hash] ?? null;

            if($existing === null){
                $additions[$hash] = $blob;
                $bytes += strlen($blob);
            }elseif($existing !== $blob){
                return null;
            }
        }

        if($bytes > self::MAX_PENDING_BYTES || count($this->pending) + count($additions) > ClientCacheBlobStatusPacket::MAX_HASHES){
            return null;
        }

        $this->pending += $additions;
        $this->pendingBytes = $bytes;
        return $batch;
    }

    /**
     * @return list<ClientCacheMissResponsePacket>
     */
    public function acknowledge(ClientCacheBlobStatusPacket $status) : array{
        $responses = [];
        $blobs = [];
        $bytes = 0;

        foreach($status->misses as $hash){
            $blob = $this->release($hash);

            if($blob === null){
                continue;
            }

            $size = strlen($blob) + 13;

            if($bytes + $size > self::MAX_RESPONSE_BYTES && $blobs !== []){
                $responses[] = new ClientCacheMissResponsePacket($blobs);
                $blobs = [];
                $bytes = 0;
            }

            $blobs[$hash] = $blob;
            $bytes += $size;
        }

        if($blobs !== []){
            $responses[] = new ClientCacheMissResponsePacket($blobs);
        }

        foreach($status->hits as $hash){
            $this->release($hash);
        }

        return $responses;
    }

    private function release(int $hash) : ?string{
        $data = $this->pending[$hash] ?? null;

        if($data !== null){
            $this->pendingBytes -= strlen($data);
            unset($this->pending[$hash]);
        }

        return $data;
    }

    public function clear() : void{
        $this->pending = [];
        $this->pendingBytes = 0;
    }
}