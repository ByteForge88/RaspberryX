<?php

declare(strict_types=1);

namespace raspberry\inventory;

use raspberry\item\Item;
use raspberry\item\ItemIds;
use raspberry\item\ItemSerializer;

use raspberry\nbt\tag\CompoundTag;
use raspberry\nbt\tag\ListTag;
use raspberry\nbt\tag\Tag;

use function in_array;

class MountInventory extends Inventory{

    public const int SLOT_SADDLE = 0;
    public const int SLOT_BODY = 1;

    /** @var array<int, list<string>> */
    private array $acceptedItems;

    /**
     * @param list<string> $saddleItems
     * @param list<string> $bodyItems
     */
    public function __construct(array $saddleItems = [ItemIds::SADDLE], array $bodyItems = [
        ItemIds::LEATHER_HORSE_ARMOR, ItemIds::COPPER_HORSE_ARMOR, ItemIds::IRON_HORSE_ARMOR,
        ItemIds::GOLDEN_HORSE_ARMOR, ItemIds::DIAMOND_HORSE_ARMOR
    ]){
        parent::__construct(2);
        $this->acceptedItems = [self::SLOT_SADDLE => $saddleItems, self::SLOT_BODY => $bodyItems];
    }

    public function accepts(int $slot, Item $item) : bool{
        return isset($this->acceptedItems[$slot]) && ($item->isNull() ||
            ($item->getCount() === 1 && in_array($item->getId(), $this->acceptedItems[$slot], true)));
    }

    /**
     * @internal
     */
    public function getSlotData() : CompoundTag{
        $slots = new ListTag([], Tag::TAG_COMPOUND);

        foreach($this->acceptedItems as $slot => $items){
            $accepted = new ListTag([], Tag::TAG_COMPOUND);

            foreach($items as $id){
                $accepted->push(new CompoundTag()->setTag("slotItem", ItemSerializer::serialize(new Item($id))));
            }

            $slots->push(new CompoundTag()
                ->setInt("slotNumber", $slot)
                ->setTag("item", ItemSerializer::serialize($this->getItem($slot)))
                ->setTag("acceptedItems", $accepted));
        }

        return new CompoundTag()->setTag("slots", $slots);
    }
}