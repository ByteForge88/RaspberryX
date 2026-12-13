<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\network\mcpe\protocol\types\AudioContentRegistration;

use raspberry\player\Player;

/**
 * The client submitted audio content for verification by the plugin's audio service.
 */
class PlayerAudioContentRegistrationEvent extends PlayerEvent{

    /**
     * @var list<AudioContentRegistration>
     */
    private array $registrations;

    /**
     * @param list<AudioContentRegistration> $registrations
     */
    public function __construct(Player $player, array $registrations){
        $this->registrations = $registrations;

        $this->player = $player;
    }

    /**
     * @return list<AudioContentRegistration>
     */
    public function getRegistrations() : array{
        return $this->registrations;
    }
}