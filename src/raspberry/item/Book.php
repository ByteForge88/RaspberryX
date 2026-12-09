<?php

declare(strict_types=1);

namespace raspberry\item;

use raspberry\nbt\tag\ByteTag;
use raspberry\nbt\tag\CompoundTag;
use raspberry\nbt\tag\IntTag;
use raspberry\nbt\tag\ListTag;
use raspberry\nbt\tag\StringTag;
use raspberry\nbt\tag\Tag;

use InvalidArgumentException;

use function array_map;
use function count;
use function preg_match;
use function trim;

class Book{

    public const int MAX_PAGES = 50;
    public const int MAX_PAGE_LENGTH = 256;
    public const int MAX_TITLE_LENGTH = 16;
    public const int GENERATION_COPY_OF_COPY = 2;

    private function __construct(){
    }

    public static function isBook(Item $item) : bool{
        return !$item->isNull() && ($item->getId() === ItemIds::WRITABLE_BOOK || $item->getId() === ItemIds::WRITTEN_BOOK);
    }

    /** @param list<string> $pages */
    public static function createWritable(array $pages = []) : Item{
        return self::setPages(new Item(ItemIds::WRITABLE_BOOK), $pages);
    }

    /** @param list<string> $pages */
    public static function createWritten(string $title, string $author, array $pages = []) : Item{
        return self::sign(self::createWritable($pages), $title, $author);
    }

    /** @return list<string> */
    public static function getPages(Item $book) : array{
        return array_map(static function(CompoundTag $page) : string{
            $text = $page->getTag("text");
            return $text instanceof StringTag ? $text->getValue() : "";
        }, self::getPageTags($book));
    }

    /** @param list<string> $pages */
    public static function setPages(Item $book, array $pages) : Item{
        if(!self::isBook($book) || count($pages) > self::MAX_PAGES){
            throw new InvalidArgumentException("Expected a book with at most " . self::MAX_PAGES . " pages");
        }

        self::setPageTags($book, array_map(self::createPage(...), $pages));
        return $book;
    }

    public static function getTitle(Item $book) : ?string{
        return $book->getId() === ItemIds::WRITTEN_BOOK ? $book->getExtraTags()->getString("title") : null;
    }

    public static function getAuthor(Item $book) : ?string{
        return $book->getId() === ItemIds::WRITTEN_BOOK ? $book->getExtraTags()->getString("author") : null;
    }

    public static function sign(Item $book, string $title, string $author) : Item{
        if($book->isNull() || $book->getId() !== ItemIds::WRITABLE_BOOK){
            throw new InvalidArgumentException("Only a book and quill can be signed");
        }

        if(trim($title) === "" || preg_match('/\A.{1,' . self::MAX_TITLE_LENGTH . '}\z/su', $title) !== 1){
            throw new InvalidArgumentException("Book titles must have between 1 and " . self::MAX_TITLE_LENGTH . " characters");
        }

        $written = $book->withId(ItemIds::WRITTEN_BOOK)->setCount(1);
        $tags = $written->getExtraTags();
        $tags->setString("title", $title)->setString("author", $author)->setInt("generation", 0);

        return $written;
    }

    public static function getGeneration(Item $book) : ?int{
        if($book->getId() !== ItemIds::WRITTEN_BOOK || $book->isNull()){
            return null;
        }

        $generation = $book->getExtraTags()->getTag("generation");

        return match(true){
            $generation === null => 0,
            $generation instanceof IntTag || $generation instanceof ByteTag => $generation->getValue(),
            default => null
        };
    }

    /**
     * Makes copies without changing the original. Copies of copies cannot be copied again.
     */
    public static function copy(Item $book, int $count = 1) : ?Item{
        $generation = self::getGeneration($book);

        if($generation === null || $generation < 0 || $generation >= self::GENERATION_COPY_OF_COPY ||
            $count < 1 || $count > $book->getMaxStackSize()){
            return null;
        }

        $copy = (clone $book)->setCount($count);
        $copy->getExtraTags()->setInt("generation", $generation + 1);
        return $copy;
    }

    /** @return list<CompoundTag> */
    public static function getPageTags(Item $book) : array{
        $pages = $book->getExtraTags()->getTag("pages");
        return $pages instanceof ListTag && $pages->getTagType() === Tag::TAG_COMPOUND ? $pages->getValue() : [];
    }

    /** @param list<CompoundTag> $pages */
    public static function setPageTags(Item $book, array $pages) : void{
        $book->getExtraTags()->setTag("pages", new ListTag($pages, Tag::TAG_COMPOUND));
    }

    public static function createPage(string $text = "") : CompoundTag{
        if(preg_match('/\A.{0,' . self::MAX_PAGE_LENGTH . '}\z/su', $text) !== 1){
            throw new InvalidArgumentException("Book pages must have at most " . self::MAX_PAGE_LENGTH . " characters");
        }

        return (new CompoundTag())->setString("text", $text)->setString("photoname", "");
    }
}
