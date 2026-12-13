<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\network\mcpe\protocol\ClientboundOnlineMusicPlaybackResponsePacket;

use raspberry\player\MusicPlaybackState;
use raspberry\player\OnlineMusicTrack;
use raspberry\player\Player;

class PlayerOnlineMusicRequestEvent extends PlayerEvent{

    private ClientboundOnlineMusicPlaybackResponsePacket $response;

    private int $requestId;

    private string $soundEventName;

    private bool $canDefer;

    public function __construct(Player $player, int $requestId, string $soundEventName, bool $canDefer){
        $this->requestId = $requestId;
        $this->soundEventName = $soundEventName;
        $this->canDefer = $canDefer;

        $this->player = $player;
        $this->response = new ClientboundOnlineMusicPlaybackResponsePacket($requestId);
    }

    public function getRequestId() : int{
        return $this->requestId;
    }

    public function getSoundEventName() : string{
        return $this->soundEventName;
    }

    /**
     * Use PENDING to complete the request later through Player::completeOnlineMusicRequest().
     * Returns false if this player has no room for another pending request.
     */
    public function setResponse(MusicPlaybackState $state, ?OnlineMusicTrack $track = null) : bool{
        if($state === MusicPlaybackState::PENDING && !$this->canDefer){
            return false;
        }

        $this->response = new ClientboundOnlineMusicPlaybackResponsePacket($this->requestId, $state, $track);
        return true;
    }

    /**
     * @internal
     */
    public function getResponse() : ClientboundOnlineMusicPlaybackResponsePacket{
        return $this->response;
    }
}