<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\event\Cancellable;
use raspberry\event\CancellableTrait;

use raspberry\player\Player;

class PlayerTransferEvent extends PlayerEvent implements Cancellable{
    use CancellableTrait;

    private string $address;

    private int $port;

    private string $message;

    public function __construct(Player $player, string $address, int $port, string $message){
        $this->address = $address;
        $this->port = $port;
        $this->message = $message;

        $this->player = $player;
    }

    public function getAddress() : string{
        return $this->address;
    }

    public function setAddress(string $address) : void{
        $this->address = $address;
    }

    public function getPort() : int{
        return $this->port;
    }

    public function setPort(int $port) : void{
        $this->port = $port;
    }

    public function getMessage() : string{
        return $this->message;
    }

    public function setMessage(string $message) : void{
        $this->message = $message;
    }
}