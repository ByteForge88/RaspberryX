<?php

declare(strict_types=1);

namespace raspberry\permission;

use InvalidArgumentException;

use function preg_match;

class Permission{

    private string $name;

    private string $description;

    private PermissionLevel $default;

    private ?PermissionManager $manager = null;

    /** @var array<string, bool> */
    private array $children;

    /**
     * @param PermissionLevel|array<string, bool> $default
     * @param array<string, bool> $children
     */
    public function __construct(string $name, string $description = "", PermissionLevel|array $default = PermissionLevel::OPERATOR, array $children = []){
        $name = PermissionManager::normalizeName($name);

        if(preg_match('/^[a-z0-9_\-]+(\.[a-z0-9_\-]+)*$/D', $name) !== 1){
            throw new InvalidArgumentException("Invalid permission name \"{$name}\": use lowercase letters, digits, '_' and '-', separated by dots");
        }

        $this->name = $name;
        $this->description = $description;
        $this->default = $default instanceof PermissionLevel ? $default : PermissionLevel::DENIED;
        $this->children = $default instanceof PermissionLevel ? $children : $default;
    }

    public function getName() : string{
        return $this->name;
    }

    /** @return array<string, bool> */
    public function getChildren() : array{
        return $this->children;
    }

    public function addChild(string $name, bool $value) : void{
        $this->children[PermissionManager::normalizeName($name)] = $value;
        $this->manager?->notifyChanged();
    }

    public function removeChild(string $name) : void{
        unset($this->children[PermissionManager::normalizeName($name)]);
        $this->manager?->notifyChanged();
    }

    /** @internal */
    public function setManager(?PermissionManager $manager) : void{
        $this->manager = $manager;
    }

    public function getDescription() : string{
        return $this->description;
    }

    public function getDefault() : PermissionLevel{
        return $this->default;
    }
}