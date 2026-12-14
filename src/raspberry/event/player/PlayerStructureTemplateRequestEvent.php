<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\network\mcpe\protocol\StructureTemplateDataRequestPacket;

use raspberry\player\Player;

use raspberry\world\structure\StructureTemplate;

class PlayerStructureTemplateRequestEvent extends PlayerEvent{

    private StructureTemplateDataRequestPacket $request;

    private ?StructureTemplate $template;

    public function __construct(Player $player, StructureTemplateDataRequestPacket $request, ?StructureTemplate $template){
        $this->player = $player;
        $this->request = clone $request;
        $this->template = $template;
    }

    public function getRequest() : StructureTemplateDataRequestPacket{
        return $this->request;
    }

    public function getTemplate() : ?StructureTemplate{
        return $this->template;
    }

    public function setTemplate(?StructureTemplate $template) : void{
        $this->template = $template;
    }
}