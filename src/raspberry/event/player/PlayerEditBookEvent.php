<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\event\Cancellable;
use raspberry\event\CancellableTrait;

use raspberry\item\Item;

use raspberry\player\Player;

class PlayerEditBookEvent extends PlayerEvent implements Cancellable{
    use CancellableTrait;

    private Item $oldBook;

    private Item $newBook;

    private int $action;

    public function __construct(Player $player, Item $oldBook, Item $newBook, int $action){
        $this->oldBook = $oldBook;
        $this->newBook = $newBook;
        $this->action = $action;

        $this->player = $player;
    }

    public function getOldBook() : Item{
        return clone $this->oldBook;
    }

    public function getNewBook() : Item{
        return $this->newBook;
    }

    public function setNewBook(Item $book) : void{
        $this->newBook = $book;
    }

    public function getAction() : int{
        return $this->action;
    }
}