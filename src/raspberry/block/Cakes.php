<?php

declare(strict_types=1);

namespace raspberry\block;

use function str_ends_with;
use function substr;

class Cakes{

    private function __construct(){
    }

    public static function hasCandle(string $name) : bool{
        return str_ends_with($name, "candle_cake");
    }

    public static function getCandleId(string $name) : ?string{
        return self::hasCandle($name) ? substr($name, 0, -5) : null;
    }
}
