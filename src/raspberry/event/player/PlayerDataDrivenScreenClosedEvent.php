<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\network\mcpe\protocol\types\DataDrivenScreenClosedReason;

use raspberry\player\Player;

class PlayerDataDrivenScreenClosedEvent extends PlayerEvent{

    private int $formId;
    private string $screenId;
    private DataDrivenScreenClosedReason $reason;

    public function __construct(Player $player, int $formId, string $screenId, DataDrivenScreenClosedReason $reason){
        $this->player = $player;
        $this->formId = $formId;
        $this->screenId = $screenId;
        $this->reason = $reason;
    }

    public function getFormId() : int{
        return $this->formId;
    }

    public function getScreenId() : string{
        return $this->screenId;
    }

    public function getReason() : DataDrivenScreenClosedReason{
        return $this->reason;
    }
}