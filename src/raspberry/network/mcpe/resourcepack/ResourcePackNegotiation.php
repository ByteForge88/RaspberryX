<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\resourcepack;

use raspberry\network\mcpe\protocol\ResourcePacksInfoPacket;
use raspberry\network\mcpe\protocol\ResourcePackStackPacket;
use raspberry\network\mcpe\protocol\ResourcePackClientResponsePacket;
use raspberry\network\mcpe\protocol\ResourcePackChunkDataPacket;
use raspberry\network\mcpe\protocol\ResourcePackChunkRequestPacket;
use raspberry\network\mcpe\protocol\ResourcePackDataInfoPacket;

use LogicException;
use UnexpectedValueException;

use function array_shift;
use function array_values;
use function explode;
use function hrtime;

class ResourcePackNegotiation{

    private const int NEW = 0;
    private const int WAITING_FOR_DOWNLOADS = 1;
    private const int WAITING_FOR_STACK = 2;
    private const int COMPLETE = 3;

    private const int TIMEOUT_NS = 30_000_000_000;

    private int $state = self::NEW;
    private int $deadlineNs = 0;

    private bool $receivedDownloadRequest = false;

    /**
     * @var list<ResourcePack>
     */
    private array $queue = [];

    private ?ResourcePack $active = null;
    private int $nextChunk = 0;

    /**
     * @var array<string, ResourcePack>
     */
    private array $packs;

    private bool $required;

    /**
     * @param array<string, ResourcePack> $packs
     */
    public function __construct(array $packs = [], bool $required = false){
        $this->packs = $packs;
        $this->required = $required;
    }

    public function begin() : ResourcePacksInfoPacket{
        if($this->state !== self::NEW){
            throw new LogicException("Resource-pack negotiation has already started");
        }

        $this->state = self::WAITING_FOR_DOWNLOADS;
        $this->deadlineNs = hrtime(true) + self::TIMEOUT_NS;

        return new ResourcePacksInfoPacket($this->packs, $this->required);
    }

    public function isComplete() : bool{
        return $this->state === self::COMPLETE;
    }

    /**
     * @return array<string, ResourcePack>
     */
    public function getPacks() : array{
        return $this->packs;
    }

    public function isExpired(int $nowNs) : bool{
        return $this->state !== self::NEW && $this->state !== self::COMPLETE && $nowNs >= $this->deadlineNs;
    }

    public function handle(ResourcePackClientResponsePacket $response) : ResourcePackStackPacket|ResourcePackDataInfoPacket|null{
        if($this->state === self::NEW || $this->state === self::COMPLETE){
            throw new UnexpectedValueException("Resource-pack response arrived outside negotiation");
        }

        if($this->isExpired(hrtime(true))){
            throw new UnexpectedValueException("Resource-pack negotiation timed out");
        }

        if($response->status === ResourcePackClientResponsePacket::CANCEL){
            throw new UnexpectedValueException("Client cancelled resource-pack negotiation");
        }

        switch($response->status){
            case ResourcePackClientResponsePacket::DOWNLOADING:
                if($this->state !== self::WAITING_FOR_DOWNLOADS || $this->receivedDownloadRequest){
                    throw new UnexpectedValueException("Unexpected or repeated resource-pack download request");
                }

                $requested = [];

                foreach($response->packIds as $id){
                    $uuid = explode("_", $id, 2)[0];
                    $pack = $this->packs[$uuid] ?? null;

                    if($pack === null || ($id !== $uuid && $id !== $pack->getNetworkId()) || isset($requested[$uuid])){
                        throw new UnexpectedValueException("Unexpected or duplicate resource-pack ID");
                    }

                    $requested[$uuid] = $pack;
                }

                $this->queue = array_values($requested);
                $this->receivedDownloadRequest = true;
                return $this->startNextDownload();

            case ResourcePackClientResponsePacket::DOWNLOADING_FINISHED:
                if($this->state !== self::WAITING_FOR_DOWNLOADS || $this->active !== null){
                    throw new UnexpectedValueException("Unexpected downloads-finished response");
                }

                $this->state = self::WAITING_FOR_STACK;
                $this->deadlineNs = hrtime(true) + self::TIMEOUT_NS;

                //Layer server packs over the client's local packs.
                return new ResourcePackStackPacket($this->packs);

            case ResourcePackClientResponsePacket::STACK_FINISHED:
                if($this->state !== self::WAITING_FOR_STACK){
                    throw new UnexpectedValueException("Client completed the resource-pack stack too early");
                }

                $this->state = self::COMPLETE;
                return null;

            default:
                throw new UnexpectedValueException("Unknown resource-pack response");
        }
    }

    /**
     * @return list<ResourcePackChunkDataPacket|ResourcePackDataInfoPacket>
     */
    public function handleChunkRequest(ResourcePackChunkRequestPacket $request) : array{
        $pack = $this->active;

        if($this->state !== self::WAITING_FOR_DOWNLOADS || $pack === null || $this->isExpired(hrtime(true)) ||
            ($request->packId !== $pack->getNetworkId() && $request->packId !== $pack->id->toString()) ||
            $request->index !== $this->nextChunk){
            throw new UnexpectedValueException("Unexpected resource-pack chunk request");
        }

        $data = $pack->readChunk($request->index);
        $packets = [new ResourcePackChunkDataPacket($request->packId, $request->index, $request->index * ResourcePack::CHUNK_SIZE, $data)];
        $this->deadlineNs = hrtime(true) + self::TIMEOUT_NS;

        if(++$this->nextChunk === $pack->getChunkCount()){
            $next = $this->startNextDownload();

            if($next !== null){
                $packets[] = $next;
            }
        }

        return $packets;
    }

    private function startNextDownload() : ?ResourcePackDataInfoPacket{
        $this->active = array_shift($this->queue);
        $this->nextChunk = 0;
        $pack = $this->active;

        if($pack === null){
            return null;
        }

        $this->deadlineNs = hrtime(true) + self::TIMEOUT_NS;
        return new ResourcePackDataInfoPacket($pack->getNetworkId(), ResourcePack::CHUNK_SIZE, $pack->getChunkCount(), $pack->size, $pack->sha256);
    }
}