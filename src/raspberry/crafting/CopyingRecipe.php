<?php

declare(strict_types=1);

namespace raspberry\crafting;

use raspberry\item\Book;
use raspberry\item\Item;
use raspberry\item\ItemIds;

use raspberry\nbt\tag\ListTag;

use raspberry\utils\UUID;

use function array_fill_keys;
use function count;

class CopyingRecipe extends CraftingRecipe{

    public const string BOOK_CLONING = "minecraft:book_cloning";
    public const string BANNER_DUPLICATION = "minecraft:banner_duplicate";

    private const string BOOK_UUID = "d1ca6b84-338e-4f2f-9c6b-76cc8b4bd98d";
    private const string BANNER_UUID = "b5c5d105-75a2-4076-af2b-923ea2bf4bf0";

    private const int MAX_COPYABLE_BANNER_PATTERNS = 6;

    private RecipeIngredient $original;
    private RecipeIngredient $blank;

    private string $uuid;

    private function __construct(string $id, string $uuid, string $original, string $blank, int $networkId){
        $this->uuid = $uuid;

        parent::__construct($id, self::BLOCK_CRAFTING_TABLE, 0, [new Item($original)], null, $networkId);
        $this->original = new RecipeIngredient($original, RecipeIngredient::ANY_META, null, [], 1);
        $this->blank = new RecipeIngredient($blank, RecipeIngredient::ANY_META, null, [], 1);
    }

    public static function book(int $networkId) : self{
        return new self(self::BOOK_CLONING, self::BOOK_UUID, ItemIds::WRITTEN_BOOK, ItemIds::WRITABLE_BOOK, $networkId);
    }

    public static function banner(int $networkId) : self{
        return new self(self::BANNER_DUPLICATION, self::BANNER_UUID, ItemIds::BANNER, ItemIds::BANNER, $networkId);
    }

    public function getUuid() : UUID{
        return UUID::fromString($this->uuid);
    }

    public function getIngredients() : array{
        return [$this->original, $this->blank];
    }

    public function match(array $grid, int $size, int $times) : ?array{
        $inputs = $times === 1 && count($grid) === $size * $size ? $this->getCopyInputs($grid) : null;

        if($inputs === null){
            return null;
        }

        [, $blanks, $originalSlot] = $inputs;
        $matched = array_fill_keys($blanks, $this->blank);

        //A book stays in the grid. Banner duplication returns both banners as the result.
        if($this->getId() === self::BANNER_DUPLICATION){
            $matched[$originalSlot] = $this->original;
        }

        return $matched;
    }

    public function getCraftedOutput(array $grid) : array{
        $inputs = $this->getCopyInputs($grid);

        if($inputs === null){
            return [];
        }

        [$original, $blanks] = $inputs;
        $copy = $this->getId() === self::BOOK_CLONING ? Book::copy($original, count($blanks)) : (clone $original)->setCount(2);

        return $copy === null ? [] : [$copy];
    }

    /**
     * @param list<Item> $grid
     * @return array{Item, list<int>, int}|null original, blank slots and original slot
     */
    private function getCopyInputs(array $grid) : ?array{
        $original = null;
        $originalSlot = 0;
        $blanks = [];
        $books = $this->getId() === self::BOOK_CLONING;

        foreach($grid as $slot => $item){
            if($item->isNull()){
                continue;
            }

            if($this->original->matches($item) && ($books || self::patternCount($item) > 0)){
                if($original !== null){
                    return null;
                }

                $original = $item;
                $originalSlot = $slot;
            }elseif($this->blank->matches($item)){
                $blanks[] = $slot;
            }else{
                return null;
            }
        }

        if($original === null || $blanks === []){
            return null;
        }

        if($books){
            $generation = Book::getGeneration($original);

            if($generation === null || $generation >= Book::GENERATION_COPY_OF_COPY || $generation < 0){
                return null;
            }
        }elseif(count($blanks) !== 1 || $grid[$blanks[0]]->getMeta() !== $original->getMeta() ||
            self::patternCount($original) > self::MAX_COPYABLE_BANNER_PATTERNS ||
            self::isSpecialBanner($original) || self::isSpecialBanner($grid[$blanks[0]])){
            return null;
        }

        return [$original, $blanks, $originalSlot];
    }

    private static function isSpecialBanner(Item $banner) : bool{
        return ($banner->getExtraTags()->getTag("Type")?->getValue() ?? 0) !== 0;
    }

    private static function patternCount(Item $banner) : int{
        $patterns = $banner->getExtraTags()->getTag("Patterns");
        return $patterns instanceof ListTag ? $patterns->count() : 0;
    }
}