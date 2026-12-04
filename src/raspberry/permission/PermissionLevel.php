<?php

declare(strict_types=1);

namespace raspberry\permission;

use InvalidArgumentException;

use function is_bool;
use function is_string;
use function strtolower;

enum PermissionLevel : string{

    /** every player ("default: true") */
    case PUBLIC = "true";

    /** server operators ("default: op") */
    case OPERATOR = "op";

    /** only the server console ("default: console") */
    case CONSOLE = "console";

    case NOT_OPERATOR = "notop";

    case DENIED = "false";

    /**
     * Reads a "default:" value. YAML turns an unquoted true into a boolean, so that is accepted too.
     */
    public static function fromValue(mixed $value) : self{
        $name = is_bool($value) ? ($value ? "true" : "false") : (is_string($value) ? strtolower($value) : "");
        $level = match($name){
            "operator", "admin", "isop", "isoperator", "isadmin" => self::OPERATOR,
            "!op", "!operator", "!admin", "notoperator", "notadmin" => self::NOT_OPERATOR,
            default => self::tryFrom($name)
        };

        if($level === null){
            throw new InvalidArgumentException("A permission default must be true, false, op, notop or console");
        }

        return $level;
    }

    /**
     * True when a sender at this level gets a permission whose default is $required.
     */
    public function includes(self $required) : bool{
        return match($required){
            self::PUBLIC => true,
            self::OPERATOR => $this === self::OPERATOR || $this === self::CONSOLE,
            self::CONSOLE => $this === self::CONSOLE,
            self::NOT_OPERATOR => $this === self::PUBLIC,
            self::DENIED => false
        };
    }
}
