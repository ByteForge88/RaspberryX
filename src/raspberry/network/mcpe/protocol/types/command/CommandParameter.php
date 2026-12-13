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

    private int $type;

    private CommandEnum|string|null $extraData;

    private int $flags;

    public function __construct(
        string $name = "args",
        int $type = AvailableCommandsPacket::ARG_TYPE_RAWTEXT,
        bool $optional = true,
        CommandEnum|string|null $extraData = null,
        int $flags = 0
    ){
        $this->type = $type;
        $this->extraData = $extraData;
        $this->flags = $flags;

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