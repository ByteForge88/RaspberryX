<?php

declare(strict_types=1);

namespace raspberry\permission;

class PermissionAttachmentInfo{

    private Permissible $permissible;

    private string $permission;

    private ?PermissionAttachment $attachment;

    private bool $value;

    public function __construct(Permissible $permissible, string $permission, ?PermissionAttachment $attachment, bool $value){
        $this->permissible = $permissible;
        $this->permission = $permission;
        $this->attachment = $attachment;
        $this->value = $value;
    }

    public function getPermissible() : Permissible{
        return $this->permissible;
    }

    public function getPermission() : string{
        return $this->permission;
    }

    public function getAttachment() : ?PermissionAttachment{
        return $this->attachment;
    }

    public function getValue() : bool{
        return $this->value;
    }
}