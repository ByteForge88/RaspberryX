<?php

declare(strict_types=1);

namespace raspberry\network\mcpe;

use raspberry\inventory\Inventory;

use raspberry\network\mcpe\protocol\types\inventory\ContainerIds;

class VirtualContainerWindow extends ContainerWindow{

    public function __construct(int $windowId, public readonly int $sessionId, public readonly Inventory $inventory){
        parent::__construct($windowId, self::TYPE_VIRTUAL_CONTAINER, [], [ContainerIds::VIRTUAL_CONTAINER], [$inventory], null, null);
    }
}