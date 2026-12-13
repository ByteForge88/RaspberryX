<?php

declare(strict_types=1);

namespace raspberry\player;

use raspberry\event\player\PlayerEditBookEvent;

use raspberry\item\Book;
use raspberry\item\Item;
use raspberry\item\ItemIds;

use raspberry\network\mcpe\protocol\BookEditPacket;

use InvalidArgumentException;

use function array_splice;
use function count;
use function max;

class BookEditor{

    private Player $player;

    public function __construct(Player $player){
        $this->player = $player;
    }

    public function handle(BookEditPacket $packet) : void{
        $player = $this->player;
        $inventory = $player->getInventory();
        $slot = $inventory->getHeldSlot();
        $book = $inventory->getItem($slot);

        if($player->isDead() || !$player->getGameMode()->allowsInteraction() || $packet->slot !== $slot ||
            $book->getId() !== ItemIds::WRITABLE_BOOK || $book->getCount() !== 1){
            return;
        }

        try{
            $edited = $this->edit($book, $packet);
        }catch(InvalidArgumentException){
            $player->getNetworkSession()->resendHeldItem();
            return;
        }

        if($edited === null){
            $player->getNetworkSession()->resendHeldItem();
            return;
        }

        $event = new PlayerEditBookEvent($player, $book, $edited, $packet->action);
        $event->call();
        $newBook = $event->getNewBook();
        $expected = $packet->action === BookEditPacket::SIGN_BOOK ? ItemIds::WRITTEN_BOOK : ItemIds::WRITABLE_BOOK;

        if($event->isCancelled() || $newBook->getId() !== $expected || $newBook->getCount() !== 1 ||
            $inventory->getHeldSlot() !== $slot || !$inventory->getItem($slot)->equals($book)){
            $player->getNetworkSession()->resendHeldItem();
            return;
        }

        $inventory->setItem($slot, $newBook);
    }

    private function edit(Item $book, BookEditPacket $packet) : ?Item{
        if($packet->action === BookEditPacket::SIGN_BOOK){
            return Book::sign($book, $packet->title, $this->player->getName());
        }

        $page = $packet->page;
        $secondary = $packet->secondaryPage;

        if($page < 0 || $page >= Book::MAX_PAGES || ($packet->action === BookEditPacket::SWAP_PAGES &&
            ($secondary < 0 || $secondary >= Book::MAX_PAGES))){
            return null;
        }

        $edited = clone $book;
        $pages = Book::getPageTags($edited);

        switch($packet->action){
            case BookEditPacket::REPLACE_PAGE:
                self::fillPages($pages, $page);
                $pages[$page] = Book::createPage($packet->text);
                break;
            case BookEditPacket::ADD_PAGE:
                if(count($pages) >= Book::MAX_PAGES){
                    return null;
                }

                self::fillPages($pages, $page - 1);
                array_splice($pages, $page, 0, [Book::createPage($packet->text)]);
                break;
            case BookEditPacket::DELETE_PAGE:
                if(!isset($pages[$page])){
                    return null;
                }

                array_splice($pages, $page, 1);
                break;
            case BookEditPacket::SWAP_PAGES:
                self::fillPages($pages, max($page, $secondary));
                [$pages[$page], $pages[$secondary]] = [$pages[$secondary], $pages[$page]];
                break;
            default:
                return null;
        }

        Book::setPageTags($edited, $pages);
        return $edited;
    }

    /** @param list<\raspberry\nbt\tag\CompoundTag> $pages */
    private static function fillPages(array &$pages, int $through) : void{
        for($page = count($pages); $page <= $through; ++$page){
            $pages[] = Book::createPage();
        }
    }
}