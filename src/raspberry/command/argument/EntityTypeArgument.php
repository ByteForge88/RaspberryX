<?php

declare(strict_types=1);

namespace raspberry\command\argument;

use raspberry\command\CommandEnum;
use raspberry\command\CommandException;
use raspberry\command\CommandSender;

use raspberry\entity\EntityFactory;

use function str_contains;
use function str_starts_with;
use function substr;

/**
 * A kind of entity that can be summoned, like zombie or minecraft:zombie. The command gets its
 * full id.
 */
class EntityTypeArgument extends EnumArgument{

    public function __construct(string $name, bool $optional = false){
        parent::__construct($name, self::createEnum(), $optional);
    }

    public function getEnum() : CommandEnum{
        return self::createEnum();
    }

    private static function createEnum() : CommandEnum{
        $names = [];

        foreach(EntityFactory::getRegistered() as $id){
            if(str_starts_with($id, "minecraft:")){
                $names[] = substr($id, 10);
            }

            $names[] = $id;
        }

        return new CommandEnum("EntityType", $names);
    }

    public function read(string $text, CommandSender $sender) : string{
        $name = parent::read($text, $sender) ?? throw new CommandException("commands.summon.failed");
        return str_contains($name, ":") ? $name : "minecraft:" . $name;
    }
}