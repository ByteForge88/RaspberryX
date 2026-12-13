<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

use raspberry\network\encoding\BinaryWriter;
use raspberry\world\Dimension;

use InvalidArgumentException;

use function count;
use function strlen;

final readonly class EnvironmentAttributeLayer{

    public const int MAX_ATTRIBUTES = 1024;

    public string $name;
    public Dimension $dimension;
    public EnvironmentAttributeLayerSettings $settings;

    /**
     * @var list<EnvironmentAttribute>
     */
    public array $attributes;

    public function __construct(string $name, Dimension $dimension, EnvironmentAttributeLayerSettings $settings, EnvironmentAttribute ...$attributes){
        if($name === "" || strlen($name) > 128 || count($attributes) > self::MAX_ATTRIBUTES){
            throw new InvalidArgumentException("Invalid environment attribute layer name or attribute count");
        }

        $this->name = $name;
        $this->dimension = $dimension;
        $this->settings = $settings;
        $this->attributes = $attributes;
    }

    public function write(BinaryWriter $writer) : void{
        $writer->writeString($this->name, 128);
        $writer->writeVarInt($this->dimension->value);
        $this->settings->write($writer);
        $writer->writeUnsignedVarInt(count($this->attributes));

        foreach($this->attributes as $attribute){
            $attribute->write($writer);
        }
    }
}