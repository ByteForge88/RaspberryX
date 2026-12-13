<?php

declare(strict_types=1);

namespace raspberry\permission;

use raspberry\plugin\PluginBase;

use InvalidArgumentException;

use function is_bool;
use function is_string;

class PermissionAttachment{

    /** @var array<string, bool> */
    private array $permissions = [];

    private PluginBase $plugin;

    private Permissible $permissible;

    public function __construct(PluginBase $plugin, Permissible $permissible){
        $this->plugin = $plugin;
        $this->permissible = $permissible;
    }

    public function getPlugin() : PluginBase{
        return $this->plugin;
    }

    public function getPermissible() : Permissible{
        return $this->permissible;
    }

    /** @return array<string, bool> */
    public function getPermissions() : array{
        return $this->permissions;
    }

    public function setPermission(Permission|string $name, bool $value) : void{
        $this->permissions[PermissionManager::normalizeName($name)] = $value;
        $this->permissible->recalculatePermissions();
    }

    /** @param array<string, bool> $permissions */
    public function setPermissions(array $permissions) : void{
        $normalized = [];

        foreach($permissions as $name => $value){
            if(!is_string($name) || !is_bool($value)){
                throw new InvalidArgumentException("Attachment permissions must be named boolean values");
            }

            $normalized[PermissionManager::normalizeName($name)] = $value;
        }

        $this->permissions = $normalized;
        $this->permissible->recalculatePermissions();
    }

    public function unsetPermission(Permission|string $name) : void{
        unset($this->permissions[PermissionManager::normalizeName($name)]);
        $this->permissible->recalculatePermissions();
    }

    public function remove() : void{
        $this->permissible->removeAttachment($this);
    }
}