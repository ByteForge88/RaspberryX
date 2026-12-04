<?php

declare(strict_types=1);

namespace raspberry\permission;

use raspberry\plugin\PluginBase;

interface Permissible{

    /**
     * The level this holder is at: public for players, operator for ops, console for the console.
     */
    public function getPermissionLevel() : PermissionLevel;

    public function hasPermission(Permission|string $name) : bool;

    public function isPermissionSet(Permission|string $name) : bool;

    public function addAttachment(PluginBase $plugin, ?string $name = null, ?bool $value = null) : PermissionAttachment;

    public function removeAttachment(PermissionAttachment $attachment) : void;

    /** @return array<string, bool> */
    public function recalculatePermissions() : array;

    /** @return array<string, PermissionAttachmentInfo> */
    public function getEffectivePermissions() : array;

    /**
     * Grants ($value true) or denies ($value false) one permission for this holder only, whatever its default.
     */
    public function setPermission(string $name, bool $value) : void;

    /**
     * Removes a grant or denial from setPermission(), so the permission's default applies again.
     */
    public function unsetPermission(string $name) : void;

}