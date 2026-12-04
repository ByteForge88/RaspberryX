<?php

declare(strict_types=1);

namespace raspberry\permission;

use raspberry\plugin\PluginBase;
use raspberry\plugin\PluginException;

use function spl_object_id;

trait PermissibleTrait{

    /** @var array<string, bool> */
    private array $permissionOverrides = [];

    /** @var array<int, PermissionAttachment> */
    private array $permissionAttachments = [];

    /** @var array<string, PermissionAttachmentInfo> */
    private array $effectivePermissions = [];

    private int $permissionRevision = -1;

    private ?PermissionLevel $calculatedPermissionLevel = null;

    abstract public function getPermissionLevel() : PermissionLevel;

    abstract protected function getPermissionManager() : PermissionManager;

    public function hasPermission(Permission|string $name) : bool{
        return ($this->getEffectivePermissions()[PermissionManager::normalizeName($name)] ?? null)?->getValue() ?? false;
    }

    public function isPermissionSet(Permission|string $name) : bool{
        return isset($this->getEffectivePermissions()[PermissionManager::normalizeName($name)]);
    }

    public function setPermission(string $name, bool $value) : void{
        $this->permissionOverrides[PermissionManager::normalizeName($name)] = $value;
        $this->recalculatePermissions();
    }

    public function unsetPermission(string $name) : void{
        unset($this->permissionOverrides[PermissionManager::normalizeName($name)]);
        $this->recalculatePermissions();
    }

    public function addAttachment(PluginBase $plugin, ?string $name = null, ?bool $value = null) : PermissionAttachment{
        if(!$plugin->isEnabled()){
            throw new PluginException("Cannot attach permissions for disabled plugin {$plugin->getName()}");
        }

        $attachment = new PermissionAttachment($plugin, $this);
        $this->permissionAttachments[spl_object_id($attachment)] = $attachment;
        $plugin->trackPermissionAttachment($attachment);

        if($name !== null && $value !== null){
            $attachment->setPermission($name, $value);
        }else{
            $this->recalculatePermissions();
        }

        return $attachment;
    }

    public function removeAttachment(PermissionAttachment $attachment) : void{
        $id = spl_object_id($attachment);

        if(isset($this->permissionAttachments[$id])){
            unset($this->permissionAttachments[$id]);
            $attachment->getPlugin()->forgetPermissionAttachment($attachment);
            $this->recalculatePermissions();
        }
    }

    /** @return array<string, bool> previous effective grants that changed */
    public function recalculatePermissions() : array{
        $previous = $this->effectivePermissions;
        $this->calculatePermissions();
        $changed = [];

        foreach($this->effectivePermissions + $previous as $name => $info){
            $before = ($previous[$name] ?? null)?->getValue() ?? false;
            $after = ($this->effectivePermissions[$name] ?? null)?->getValue() ?? false;

            if($before !== $after){
                $changed[$name] = $before;
            }
        }

        if($changed !== []){
            $this->onPermissionsChanged();
        }

        return $changed;
    }

    /** @return array<string, PermissionAttachmentInfo> */
    public function getEffectivePermissions() : array{
        if($this->permissionRevision !== $this->getPermissionManager()->getRevision() || $this->calculatedPermissionLevel !== $this->getPermissionLevel()){
            $this->calculatePermissions();
        }

        return $this->effectivePermissions;
    }

    private function clearPermissionAttachments() : void{
        foreach($this->permissionAttachments as $attachment){
            $attachment->getPlugin()->forgetPermissionAttachment($attachment);
        }

        $this->permissionAttachments = [];
        $this->effectivePermissions = [];
        $this->permissionRevision = -1;
    }

    protected function onPermissionsChanged() : void{

    }

    private function calculatePermissions() : void{
        $manager = $this->getPermissionManager();
        $this->calculatedPermissionLevel = $this->getPermissionLevel();
        $this->permissionRevision = $manager->getRevision();
        $this->effectivePermissions = $manager->calculate($this, $this->calculatedPermissionLevel, $this->permissionAttachments, $this->permissionOverrides);
    }
}
