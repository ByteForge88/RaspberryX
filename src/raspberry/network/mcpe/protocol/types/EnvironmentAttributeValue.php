<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

use raspberry\network\encoding\BinaryWriter;

use InvalidArgumentException;

use function array_is_list;
use function count;
use function in_array;
use function is_array;
use function is_bool;
use function is_finite;
use function is_float;
use function is_int;

final readonly class EnvironmentAttributeValue{

    /**
     * @var bool|float|list<int>|string
     */
    public bool|float|array|string $value;
    public string $operation;
    public ?float $min;
    public ?float $max;

    /**
     * @param bool|float|list<int>|string $value A boolean, number, RGBA channels or string
     */
    public function __construct(bool|float|array|string $value, string $operation = "override", ?float $min = null, ?float $max = null){
        $operations = match(true){
            is_bool($value) => ["override", "alpha_blend", "and", "nand", "or", "nor", "xor", "xnor"],
            is_float($value) => ["override", "alpha_blend", "add", "subtract", "multiply", "minimum", "maximum"],
            is_array($value) => ["override", "alpha_blend", "add", "subtract", "multiply"],
            default => ["override"]
        };

        if(!in_array($operation, $operations, true)){
            throw new InvalidArgumentException("Invalid environment attribute operation");
        }

        if(is_array($value)){
            if(!array_is_list($value) || count($value) !== 4){
                throw new InvalidArgumentException("An environment color needs four RGBA channels");
            }

            foreach($value as $channel){
                if(!is_int($channel) || $channel < 0 || $channel > 255){
                    throw new InvalidArgumentException("Invalid environment color channel");
                }
            }
        }

        if(is_float($value)){
            if(!is_finite($value) || ($min !== null && !is_finite($min)) || ($max !== null && !is_finite($max)) ||
                ($min !== null && $max !== null && $min > $max)){
                throw new InvalidArgumentException("Invalid numeric environment attribute or bounds");
            }
        }elseif($min !== null || $max !== null){
            throw new InvalidArgumentException("Only numeric environment attributes accept bounds");
        }

        $this->value = $value;
        $this->operation = $operation;
        $this->min = $min;
        $this->max = $max;
    }

    public function write(BinaryWriter $writer) : void{
        $value = $this->value;

        if(is_bool($value)){
            $writer->writeUnsignedVarInt(0);
            $writer->writeBool($value);
        }elseif(is_float($value)){
            $writer->writeUnsignedVarInt(1);
            $writer->writeFloat($value);
        }elseif(is_array($value)){
            $writer->writeUnsignedVarInt(2);

            foreach($value as $channel){
                $writer->writeInt($channel);
            }
        }else{
            $writer->writeUnsignedVarInt(3);
            $writer->writeString($value);
        }

        $writer->writeString($this->operation);

        if(is_float($value)){
            foreach([$this->min, $this->max] as $bound){
                $writer->writeBool($bound !== null);

                if($bound !== null){
                    $writer->writeFloat($bound);
                }
            }
        }
    }
}