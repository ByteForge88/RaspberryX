<?php

declare(strict_types=1);

namespace raspberry\permission;

use raspberry\Server;

use Closure;
use InvalidArgumentException;

use function array_keys;
use function array_values;
use function is_array;
use function is_bool;
use function is_string;
use function ksort;
use function str_starts_with;
use function strtolower;
use function substr;
use function trim;

class PermissionManager{

    /** @var array<string, Permission> */
    private array $permissions = [];

    private int $revision = 0;

    private ?Closure $onChanged;

    public function __construct(?Closure $onChanged = null){
        $this->onChanged = $onChanged;
    }

    /** @internal */
    public function notifyChanged() : void{
        ++$this->revision;
        $this->onChanged?->__invoke();
    }

    public static function getInstance() : self{
        return Server::getInstance()->getPermissionManager();
    }

    public static function normalizeName(Permission|string $permission) : string{
        $name = strtolower(trim($permission instanceof Permission ? $permission->getName() : $permission));

        if(str_starts_with($name, "pocketmine.command.")){
            return "raspberry.command." . match($name = substr($name, 19)){
                "ban.player" => "ban",
                "ban.ip" => "ban-ip",
                "ban.list" => "banlist",
                "unban.player" => "pardon",
                "unban.ip" => "pardon-ip",
                "op.give" => "op",
                "op.take" => "deop",
                "kill.self" => "kill",
                "save.perform" => "save-all",
                "save.enable" => "save-on",
                "save.disable" => "save-off",
                default => $name
            };
        }

        return $name;
    }

    public function register(Permission $permission) : void{
        $name = $permission->getName();

        if(isset($this->permissions[$name])){
            throw new InvalidArgumentException("Permission \"{$name}\" is already registered");
        }

        $permission->setManager($this);
        $this->permissions[$name] = $permission;
        ksort($this->permissions);
        $this->notifyChanged();
    }

    public function addPermission(Permission $permission) : void{
        $this->register($permission);
    }

    /** @return list<Permission> */
    public function registerAll(array $permissions) : array{
        $parsed = [];

        foreach($permissions as $name => $data){
            if(!is_string($name) || !is_array($data)){
                throw new InvalidArgumentException("A permission must be a name followed by its properties");
            }

            $description = $data["description"] ?? "";
            $children = $data["children"] ?? [];

            if(!is_string($description) || !is_array($children)){
                throw new InvalidArgumentException("Invalid description or children for permission {$name}");
            }

            foreach($children as $child => $grant){
                if(!is_string($child) || !is_bool($grant)){
                    throw new InvalidArgumentException("Permission child values must be true or false");
                }
            }

            $permission = new Permission($name, $description, PermissionLevel::fromValue($data["default"] ?? false), $children);
            $key = $permission->getName();

            if(isset($parsed[$key]) || isset($this->permissions[$key])){
                throw new InvalidArgumentException("Permission \"{$key}\" is already registered");
            }

            $parsed[$key] = $permission;
        }

        if($parsed !== []){
            foreach($parsed as $permission){
                $permission->setManager($this);
            }

            $this->permissions += $parsed;
            ksort($this->permissions);
            $this->notifyChanged();
        }

        return array_values($parsed);
    }

    public function unregister(string $name) : void{
        $name = self::normalizeName($name);

        if(isset($this->permissions[$name])){
            $this->permissions[$name]->setManager(null);
            unset($this->permissions[$name]);
            $this->notifyChanged();
        }
    }

    public function removePermission(Permission|string $name) : void{
        $this->unregister(self::normalizeName($name));
    }

    public function get(string $name) : ?Permission{
        return $this->permissions[self::normalizeName($name)] ?? null;
    }

    public function getPermission(string $name) : ?Permission{
        return $this->get($name);
    }

    /**
     * A permission can be declared on its own or as a child of another permission.
     */
    public function isDeclared(string $name) : bool{
        $name = self::normalizeName($name);

        if(isset($this->permissions[$name])){
            return true;
        }

        foreach($this->permissions as $permission){
            foreach(array_keys($permission->getChildren()) as $child){
                if(self::normalizeName($child) === $name){
                    return true;
                }
            }
        }

        return false;
    }

    /** @return array<string, Permission> */
    public function getAll() : array{
        return $this->permissions;
    }

    public function getDefault(string $name) : PermissionLevel{
        return $this->get($name)?->getDefault() ?? PermissionLevel::DENIED;
    }

    /** @internal */
    public function getRevision() : int{
        return $this->revision;
    }

    /**
     * @internal
     * @param array<int, PermissionAttachment> $attachments
     * @param array<string, bool> $overrides
     * @return array<string, PermissionAttachmentInfo>
     */
    public function calculate(Permissible $permissible, PermissionLevel $level, array $attachments, array $overrides) : array{
        $roots = [];
        $effective = [];

        foreach($this->permissions as $name => $permission){
            if($level->includes($permission->getDefault())){
                $roots[] = $name;
                $effective[$name] = new PermissionAttachmentInfo($permissible, $name, null, true);
            }
        }

        foreach($roots as $root){
            if($effective[$root]->getValue()){
                $this->apply($permissible, $this->permissions[$root]->getChildren(), false, null, $effective, [$root => true]);
            }
        }

        foreach($attachments as $attachment){
            if($attachment->getPlugin()->isEnabled()){
                $this->apply($permissible, $attachment->getPermissions(), false, $attachment, $effective);
            }
        }

        $this->apply($permissible, $overrides, false, null, $effective);

        return $effective;
    }

    /**
     * @param array<string, bool> $permissions
     * @param array<string, PermissionAttachmentInfo> $effective
     * @param array<string, true> $path
     */
    private function apply(Permissible $permissible, array $permissions, bool $invert, ?PermissionAttachment $attachment, array &$effective, array $path = []) : void{
        foreach($permissions as $name => $grant){
            $name = self::normalizeName($name);

            if(isset($path[$name])){
                continue;
            }

            $value = $grant !== $invert;
            $effective[$name] = new PermissionAttachmentInfo($permissible, $name, $attachment, $value);
            $children = ($this->permissions[$name] ?? null)?->getChildren() ?? [];

            if($children !== []){
                $this->apply($permissible, $children, !$value, $attachment, $effective, $path + [$name => true]);
            }
        }
    }
}