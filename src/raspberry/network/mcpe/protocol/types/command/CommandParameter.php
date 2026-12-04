<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types\command;

use raspberry\command\CommandEnum;
use raspberry\command\argument\StringArgument;

use raspberry\network\mcpe\protocol\AvailableCommandsPacket;

/**
 * Describes one argument in a plugin command's Bedrock overload.
 */
class CommandParameter extends StringArgument{

    public function __construct(
        string $name = "args",
        private int $type = AvailableCommandsPacket::ARG_TYPE_RAWTEXT,
        bool $optional = true,
        private CommandEnum|string|null $extraData = null,
        private int $flags = 0
    ){
        parent::__construct($name, $optional, $extraData instanceof CommandEnum ? $extraData : null);
    }

    public function getNetworkType() : int{
        return $this->type;
    }

    public function getPostfix() : ?string{
        return is_string($this->extraData) ? $this->extraData : null;
    }

    public function getNetworkOptions() : int{
        return $this->flags;
    }

    public function getTypeName() : string{
        return $this->getEnum()?->getName() ?? match($this->type){
            AvailableCommandsPacket::ARG_TYPE_INT => "int",
            AvailableCommandsPacket::ARG_TYPE_FLOAT => "float",
            AvailableCommandsPacket::ARG_TYPE_TARGET => "target",
            AvailableCommandsPacket::ARG_TYPE_POSITION => "position",
            default => "string"
        };
    }
}
