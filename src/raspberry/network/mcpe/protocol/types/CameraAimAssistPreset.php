<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

use raspberry\network\encoding\BinaryWriter;

use InvalidArgumentException;

use function array_is_list;
use function count;

final readonly class CameraAimAssistPreset{

    public string $name;

    public ?string $defaultCategory;

    public ?string $handCategory;

    /**
     * @var array<string, string>
     */
    public array $itemSettings;

    /**
     * @var list<string>
     */
    public array $excludedBlocks;

    /**
     * @var list<string>
     */
    public array $excludedEntities;

    /**
     * @var list<string>
     */
    public array $excludedBlockTags;

    /**
     * @var list<string>
     */
    public array $excludedEntityFamilies;

    /**
     * @var list<string>
     */
    public array $liquidTargetingItems;

    /**
     * @param array<string, string> $itemSettings
     * @param list<string> $excludedBlocks
     * @param list<string> $excludedEntities
     * @param list<string> $excludedBlockTags
     * @param list<string> $excludedEntityFamilies
     * @param list<string> $liquidTargetingItems
     */
    public function __construct(
        string $name,
        ?string $defaultCategory = null,
        ?string $handCategory = null,
        array $itemSettings = [],
        array $excludedBlocks = [],
        array $excludedEntities = [],
        array $excludedBlockTags = [],
        array $excludedEntityFamilies = [],
        array $liquidTargetingItems = []
    ){
        $this->name = $name;
        $this->defaultCategory = $defaultCategory;
        $this->handCategory = $handCategory;
        $this->itemSettings = $itemSettings;
        $this->excludedBlocks = $excludedBlocks;
        $this->excludedEntities = $excludedEntities;
        $this->excludedBlockTags = $excludedBlockTags;
        $this->excludedEntityFamilies = $excludedEntityFamilies;
        $this->liquidTargetingItems = $liquidTargetingItems;

        if(preg_match('/^[a-z0-9_]+:[a-z0-9_.-]+$/D', $name) !== 1 || strlen($name) > 256){
            throw new InvalidArgumentException("Invalid camera aim-assist preset name");
        }

        foreach($this->getTargetLists() as $targets){
            if(!array_is_list($targets)){
                throw new InvalidArgumentException("Camera aim-assist exclusions and liquid targets must be lists");
            }

            foreach($targets as $target){
                self::validateName($target);
            }
        }

        foreach($itemSettings as $item => $category){
            self::validateName($item);
            self::validateName($category);
        }

        foreach([$defaultCategory, $handCategory] as $category){
            if($category !== null){
                self::validateName($category);
            }
        }
    }

    public function write(BinaryWriter $writer) : void{
        $writer->writeString($this->name, 256);

        foreach($this->getTargetLists() as $targets){
            $writer->writeUnsignedVarInt(count($targets));

            foreach($targets as $target){
                $writer->writeString($target, 256);
            }
        }

        $writer->writeUnsignedVarInt(count($this->itemSettings));
        foreach($this->itemSettings as $item => $category){
            $writer->writeString($item, 256);
            $writer->writeString($category, 256);
        }

        foreach([$this->defaultCategory, $this->handCategory] as $category){
            $writer->writeBool($category !== null);

            if($category !== null){
                $writer->writeString($category, 256);
            }
        }
    }

    /**
     * @return list<list<string>>
     */
    private function getTargetLists() : array{
        return [$this->excludedBlocks, $this->excludedEntities, $this->excludedBlockTags, $this->excludedEntityFamilies, $this->liquidTargetingItems];
    }

    private static function validateName(mixed $name) : void{
        if(!is_string($name) || $name === "" || strlen($name) > 256){
            throw new InvalidArgumentException("Invalid name in camera aim-assist preset");
        }
    }
}