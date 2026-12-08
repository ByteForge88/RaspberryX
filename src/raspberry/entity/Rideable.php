<?php

declare(strict_types=1);

namespace raspberry\entity;

use raspberry\math\Vector3;

use raspberry\player\Player;

interface Rideable{

    public function getId() : int;

    public function getDriver() : ?Player;

    /** @return list<Player|Mob> */
    public function getPassengers() : array;

    public function getMaxPassengers() : int;

    public function canBoard(Player $player) : bool;

    public function addPassenger(Player $player) : bool;

    /** @return array<int, Player> */
    public function getViewers() : array;

    public function getSeat(Player $rider) : Vector3;

    public function getRiderRotationLock() : ?float;

    public function getRiderRotationOffset() : float;

    public function removePassenger(Player $player, ?Vector3 $at = null, bool $immediate = false) : void;

    public function sendLinksTo(Player $viewer) : void;
}
