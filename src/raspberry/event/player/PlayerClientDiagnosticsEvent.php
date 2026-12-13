<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\network\mcpe\protocol\ServerboundDiagnosticsPacket;

use raspberry\player\Player;

/**
 * The player reported performance measurements from their client.
 */
class PlayerClientDiagnosticsEvent extends PlayerEvent{

    private ServerboundDiagnosticsPacket $report;

    public function __construct(Player $player, ServerboundDiagnosticsPacket $report){
        $this->player = $player;
        $this->report = clone $report;
    }

    public function getReport() : ServerboundDiagnosticsPacket{
        return clone $this->report;
    }
}