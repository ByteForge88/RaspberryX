<?php

declare(strict_types=1);

namespace raspberry\entity;

use raspberry\nbt\NbtSerializer;
use raspberry\nbt\tag\CompoundTag;
use raspberry\nbt\tag\ListTag;
use raspberry\nbt\tag\Tag;

use raspberry\network\mcpe\protocol\AvailableActorIdentifiersPacket;

use InvalidArgumentException;
use RuntimeException;
use UnexpectedValueException;

use function dirname;
use function file_get_contents;
use function is_array;
use function json_decode;

use const JSON_THROW_ON_ERROR;

final class ActorIdentifierRegistry{

    /**
     * @var array<string, ActorIdentifier>
     */
    private array $entries = [];

    /**
     * @var array<int, true>
     */
    private array $runtimeIds = [];

    private ?AvailableActorIdentifiersPacket $packet = null;

    public static function loadVanilla() : self{
        $path = dirname(__DIR__, 3) . "/resources/vanilla/actor_identifiers.json";
        $contents = @file_get_contents($path);

        if($contents === false){
            throw new RuntimeException("Cannot read actor identifiers: {$path}");
        }

        $data = json_decode($contents, true, 8, JSON_THROW_ON_ERROR);

        if(!is_array($data["entries"] ?? null)){
            throw new UnexpectedValueException("Actor identifiers have an invalid layout: {$path}");
        }

        $registry = new self();

        foreach($data["entries"] as [$id, $runtimeId, $baseId, $hasSpawnEgg, $summonable]){
            $registry->register(new ActorIdentifier($id, $runtimeId, $baseId, $hasSpawnEgg, $summonable));
        }

        return $registry;
    }

    public function register(ActorIdentifier $entry) : void{
        if(isset($this->entries[$entry->id]) || isset($this->runtimeIds[$entry->runtimeId])){
            throw new InvalidArgumentException("Actor identifier or runtime ID is already registered: {$entry->id}");
        }

        $this->entries[$entry->id] = $entry;
        $this->runtimeIds[$entry->runtimeId] = true;
        $this->packet = null;
    }

    public function get(string $id) : ?ActorIdentifier{
        return $this->entries[$id] ?? null;
    }

    /**
     * @return array<string, ActorIdentifier>
     */
    public function getAll() : array{
        return $this->entries;
    }

    public function createPacket() : AvailableActorIdentifiersPacket{
        if($this->packet === null){
            $list = new ListTag([], Tag::TAG_COMPOUND);

            foreach($this->entries as $entry){
                $list->push($entry->toNbt());
            }

            $data = (new CompoundTag())->setTag("idlist", $list);
            $this->packet = new AvailableActorIdentifiersPacket(NbtSerializer::network()->write($data));
        }

        return $this->packet;
    }
}