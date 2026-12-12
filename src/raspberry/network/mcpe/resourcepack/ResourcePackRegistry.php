<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\resourcepack;

use raspberry\network\mcpe\protocol\ResourcePackClientResponsePacket;

use raspberry\utils\UUID;

use InvalidArgumentException;

use function class_alias;
use function class_exists;
use function count;

class ResourcePackRegistry{

    /**
     * @var array<string, ResourcePack>
     */
    private array $packs = [];

    private bool $required = false;

    public function addPack(string $path) : ResourcePack{
        if(count($this->packs) >= ResourcePackClientResponsePacket::MAX_PACKS){
            throw new InvalidArgumentException("Too many registered resource packs");
        }

        $pack = ResourcePack::fromFile($path);
        $key = $pack->id->toString();

        if(isset($this->packs[$key])){
            throw new InvalidArgumentException("A resource pack with ID {$key} is already registered");
        }

        $this->packs[$key] = $pack;
        return $pack;
    }

    public function removePack(UUID $id) : void{
        unset($this->packs[$id->toString()]);
    }

    /**
     * @return array<string, ResourcePack>
     */
    public function getPacks() : array{
        return $this->packs;
    }

    public function setRequired(bool $required) : void{
        $this->required = $required;
    }

    public function arePacksRequired() : bool{
        return $this->required && $this->packs !== [];
    }
}

if(!class_exists(ResourcePackManager::class, false)){
    class_alias(ResourcePackRegistry::class, ResourcePackManager::class);
}