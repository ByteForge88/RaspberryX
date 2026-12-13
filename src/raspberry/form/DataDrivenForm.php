<?php

declare(strict_types=1);

namespace raspberry\form;

use Closure;
use InvalidArgumentException;

use function count;
use function is_finite;

final class DataDrivenForm{

    /**
     * @var array<string, float|bool|string>
     */
    private array $values;

    /**
     * @var array<string, array{path: string, writable: bool, button: bool, callback: ?Closure, range: ?array{float, float}}>
     */
    private array $fields = [];

    public function __construct(string $title){
        $this->values = ["title" => $title, "style_id" => "modalForm", "top_close_button_visible" => true];
    }

    public function label(string $key, string $text) : self{
        return $this->add($key, "label", "text", ["text" => $text]);
    }

    public function toggle(string $key, string $label, bool $value = false, ?Closure $onChange = null) : self{
        return $this->add($key, "toggle", "toggled", ["label" => $label, "toggled" => $value], $onChange);
    }

    public function textField(string $key, string $label, string $value = "", ?Closure $onChange = null) : self{
        return $this->add($key, "textfield", "text", ["label" => $label, "text" => $value], $onChange);
    }

    public function slider(string $key, string $label, float $min, float $max, float $value, float $step = 1.0, ?Closure $onChange = null) : self{
        if(!is_finite($min) || !is_finite($max) || !is_finite($value) || !is_finite($step) || $min >= $max || $value < $min || $value > $max || $step <= 0.0){
            throw new InvalidArgumentException("Invalid data-driven slider range or value");
        }

        return $this->add($key, "slider", "value", ["label" => $label, "value" => $value, "minValue" => $min, "maxValue" => $max, "step" => $step], $onChange, [$min, $max]);
    }

    public function button(string $key, string $label, Closure $onClick) : self{
        return $this->add($key, "button", "onClick", ["label" => $label, "onClick" => 0.0], $onClick);
    }

    /**
     * @internal
     * @return array<string, float|bool|string>
     */
    public function getValues() : array{
        return $this->values + ["layout.length" => (float) count($this->fields)];
    }

    /**
     * @internal
     * @return array<string, array{path: string, writable: bool, button: bool, callback: ?Closure, range: ?array{float, float}}>
     */
    public function getFields() : array{
        return $this->fields;
    }

    /**
     * @param array<string, float|bool|string> $properties
     * @param array{float, float}|null $range
     */
    private function add(string $key, string $type, string $valuePath, array $properties, ?Closure $callback = null, ?array $range = null) : self{
        if($key === "" || isset($this->fields[$key])){
            throw new InvalidArgumentException("Data-driven form keys must be non-empty and unique");
        }

        $path = "layout[" . count($this->fields) . "].";
        $this->fields[$key] = ["path" => $path . $valuePath, "writable" => $type !== "label", "button" => $type === "button", "callback" => $callback, "range" => $range];

        foreach([$type . "_visible" => true, "visible" => true] + $properties as $property => $value){
            $this->values[$path . $property] = $value;
        }

        return $this;
    }
}