<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

use raspberry\network\encoding\BinaryWriter;

use InvalidArgumentException;

use function gettype;
use function strlen;

final readonly class EnvironmentAttribute{

    public string $name;
    public EnvironmentAttributeValue $value;
    public ?EnvironmentAttributeTransition $transition;

    public function __construct(string $name, EnvironmentAttributeValue $value, ?EnvironmentAttributeTransition $transition = null){
        if($name === "" || strlen($name) > 128 || ($transition !== null && gettype($value->value) !== gettype($transition->from->value))){
            throw new InvalidArgumentException("Invalid environment attribute name or transition value type");
        }

        $this->name = $name;
        $this->value = $value;
        $this->transition = $transition;
    }

    public function write(BinaryWriter $writer) : void{
        $writer->writeString($this->name, 128);

        if($this->transition === null){
            $writer->writeUnsignedVarInt(0);
            $this->value->write($writer);
            return;
        }

        $writer->writeUnsignedVarInt($this->transition->noiseName === null ? 1 : 2);
        $this->transition->from->write($writer);
        $this->value->write($writer);
        $this->transition->write($writer);
    }
}