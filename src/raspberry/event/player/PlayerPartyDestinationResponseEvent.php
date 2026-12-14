<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\network\mcpe\protocol\SendPartyDestinationCookiePacket;
use raspberry\network\mcpe\protocol\types\PartyDestinationCookieIntent;

use raspberry\player\Player;

class PlayerPartyDestinationResponseEvent extends PlayerEvent{

    private SendPartyDestinationCookiePacket $request;

    private bool $accepted;

    public function __construct(Player $player, SendPartyDestinationCookiePacket $request, bool $accepted){
        $this->player = $player;
        $this->request = $request;
        $this->accepted = $accepted;
    }

    public function getCookie() : string{
        return $this->request->cookie;
    }

    public function getIntent() : PartyDestinationCookieIntent{
        return $this->request->intent;
    }

    public function getDestinationName() : string{
        return $this->request->destinationName;
    }

    public function isAccepted() : bool{
        return $this->accepted;
    }
}