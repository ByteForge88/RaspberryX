<?php

declare(strict_types=1);

namespace raspberry\form;

use raspberry\network\mcpe\protocol\types\DataStoreEntry;
use raspberry\network\mcpe\protocol\types\DataStoreOperation;

use Closure;
use InvalidArgumentException;

use function array_values;
use function gettype;
use function strlen;

/**
 * @internal
 */
final class DataDrivenFormInstance{

    /**
     * @var array<string, DataStoreEntry>
     */
    private array $entries = [];

    /**
     * @var array<string, string>
     */
    private array $names = [];

    /**
     * @var array<string, array{path: string, writable: bool, button: bool, callback: ?Closure, range: ?array{float, float}}>
     */
    private array $fields = [];

    public function __construct(int $formId, DataDrivenForm $form){
        $prefix = "minecraft.custom_form_data_{$formId}.";

        foreach($form->getValues() as $path => $value){
            if(is_string($value) && strlen($value) > DataStoreEntry::MAX_UPDATE_STRING_LENGTH){
                throw new InvalidArgumentException("Data-driven form text is too long");
            }

            $name = $prefix . $path;
            $this->entries[$name] = new DataStoreEntry($name, $value);
        }

        foreach($form->getFields() as $key => $field){
            $name = $prefix . $field["path"];
            $this->names[$key] = $name;
            $this->fields[$name] = $field;
        }
    }

    /**
     * @return list<DataStoreEntry>
     */
    public function getEntries() : array{
        return array_values($this->entries);
    }

    public function getValue(string $key) : float|bool|string|null{
        return $this->entries[$this->names[$key] ?? ""]->value ?? null;
    }

    public function setValue(string $key, float|bool|string $value) : ?DataStoreEntry{
        $name = $this->names[$key] ?? null;

        if($name === null || $this->fields[$name]["button"]){
            return null;
        }

        if(!$this->acceptsValue($name, $value)){
            throw new InvalidArgumentException("Invalid value for data-driven form field {$key}");
        }

        return $this->entries[$name] = new DataStoreEntry($name, $value, $this->entries[$name]->updateCount + 1);
    }

    public function applyUpdate(DataStoreEntry $update) : ?Closure{
        $field = $this->fields[$update->name] ?? null;

        if($field === null || !$field["writable"] || $update->value === null ||
            $update->updateCount !== $this->entries[$update->name]->updateCount + 1 ||
            !$this->acceptsValue($update->name, $update->value) || ($field["button"] && $update->value <= 0)){
            return null;
        }

        $this->entries[$update->name] = $update;
        return $field["callback"];
    }

    /**
     * @return list<DataStoreEntry>
     */
    public function getRemovals() : array{
        $entries = [];

        foreach($this->entries as $entry){
            $entries[] = new DataStoreEntry($entry->name, null, 0, DataStoreOperation::REMOVE);
        }

        return $entries;
    }

    private function acceptsValue(string $name, float|bool|string $value) : bool{
        $range = $this->fields[$name]["range"];
        return gettype($value) === gettype($this->entries[$name]->value) &&
            (!is_string($value) || strlen($value) <= DataStoreEntry::MAX_UPDATE_STRING_LENGTH) &&
            ($range === null || ($value >= $range[0] && $value <= $range[1]));
    }
}