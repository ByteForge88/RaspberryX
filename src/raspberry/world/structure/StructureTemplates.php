<?php

declare(strict_types=1);

namespace raspberry\world\structure;

use raspberry\network\mcpe\protocol\StructureTemplateDataRequestPacket;

use InvalidArgumentException;

use function strlen;

final class StructureTemplates{

    /**
     * @var array<string, StructureTemplate>
     */
    private array $templates = [];

    public function register(string $name, StructureTemplate $template) : void{
        if($name === "" || strlen($name) > StructureTemplateDataRequestPacket::MAX_NAME_BYTES){
            throw new InvalidArgumentException("Invalid structure template name");
        }

        if(isset($this->templates[$name])){
            throw new InvalidArgumentException("Structure template is already registered: {$name}");
        }

        $this->templates[$name] = $template;
    }

    public function get(string $name) : ?StructureTemplate{
        return $this->templates[$name] ?? null;
    }

    public function unregister(string $name) : void{
        unset($this->templates[$name]);
    }
}