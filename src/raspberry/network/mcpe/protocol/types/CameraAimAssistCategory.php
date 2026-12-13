<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

use raspberry\network\encoding\BinaryWriter;

use InvalidArgumentException;

use function count;

final readonly class CameraAimAssistCategory{

    public string $name;

    /**
     * @var array<string, int>
     */
    public array $entities;

    /**
     * @var array<string, int>
     */
    public array $blocks;

    /**
     * @var array<string, int>
     */
    public array $blockTags;

    /**
     * @var array<string, int>
     */
    public array $entityFamilies;

    public ?int $entityDefault;

    public ?int $blockDefault;

    /**
     * @param array<string, int> $entities
     * @param array<string, int> $blocks
     * @param array<string, int> $blockTags
     * @param array<string, int> $entityFamilies
     */
    public function __construct(
        string $name,
        array $entities = [],
        array $blocks = [],
        array $blockTags = [],
        array $entityFamilies = [],
        ?int $entityDefault = null,
        ?int $blockDefault = null
    ){
        $this->name = $name;
        $this->entities = $entities;
        $this->blocks = $blocks;
        $this->blockTags = $blockTags;
        $this->entityFamilies = $entityFamilies;
        $this->entityDefault = $entityDefault;
        $this->blockDefault = $blockDefault;

        if(preg_match('/^[a-z0-9_]+:[a-z0-9_.-]+$/D', $name) !== 1 || strlen($name) > 256){
            throw new InvalidArgumentException("Invalid camera aim-assist category name");
        }

        foreach([$entities, $blocks, $blockTags, $entityFamilies] as $priorities){
            foreach($priorities as $id => $priority){
                if(!is_string($id) || $id === "" || strlen($id) > 256 || !is_int($priority) || $priority < 0 || $priority > 100){
                    throw new InvalidArgumentException("Aim-assist target names and priorities must be valid");
                }
            }
        }

        foreach([$entityDefault, $blockDefault] as $priority){
            if($priority !== null && ($priority < 0 || $priority > 100)){
                throw new InvalidArgumentException("Aim-assist priority must be between 0 and 100");
            }
        }
    }

    public function write(BinaryWriter $writer) : void{
        $writer->writeString($this->name, 256);

        foreach([$this->entities, $this->blocks, $this->blockTags, $this->entityFamilies] as $priorities){
            $writer->writeUnsignedVarInt(count($priorities));

            foreach($priorities as $id => $priority){
                $writer->writeString($id, 256);
                $writer->writeInt($priority);
            }
        }

        foreach([$this->entityDefault, $this->blockDefault] as $priority){
            $writer->writeBool($priority !== null);

            if($priority !== null){
                $writer->writeInt($priority);
            }
        }
    }
}