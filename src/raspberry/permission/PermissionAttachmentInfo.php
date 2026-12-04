<?php

declare(strict_types=1);

namespace raspberry\permission;

class PermissionAttachmentInfo{

    public function __construct(private Permissible $permissible, private string $permission, private ?PermissionAttachment $attachment, private bool $value){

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
