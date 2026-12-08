<?php

declare(strict_types=1);

namespace raspberry\block\entity;

use raspberry\Server;

use raspberry\item\Item;
use raspberry\item\ItemIds;
use raspberry\item\ItemSerializer;

use raspberry\nbt\NbtException;
use raspberry\nbt\tag\CompoundTag;
use raspberry\nbt\tag\ListTag;
use raspberry\nbt\tag\StringTag;
use raspberry\nbt\tag\Tag;

use raspberry\player\Player;

use raspberry\world\World;

use function array_map;
use function array_values;
use function min;
use function preg_match;

class DecoratedPot extends BlockEntity{

    private const array DEFAULT_SHERDS = [ItemIds::BRICK, ItemIds::BRICK, ItemIds::BRICK, ItemIds::BRICK];
    private const int SIDES = 4;

    /** @var list<string> */
    private array $sherds = self::DEFAULT_SHERDS;

    private ?Item $stored = null;

    public function getSaveId() : string{
        return "DecoratedPot";
    }

    public function insert(Item $item) : bool{
        if($item->isNull() || ($this->stored !== null && (!$this->stored->equals($item, false) ||
            $this->stored->getCount() >= $this->stored->getMaxStackSize()))){
            return false;
        }

        $this->stored = (clone $item)->setCount(($this->stored?->getCount() ?? 0) + 1);
        $this->setChanged();
        return true;
    }

    public function getSignal() : int{
        return $this->stored === null ? 0 : 1 + (int) (14 * $this->stored->getCount() / $this->stored->getMaxStackSize());
    }

    public function onPlace(Item $item, Player $player, int $face) : void{
        $this->readSherds($item->getExtraTags());
    }

    public function readData(CompoundTag $nbt) : void{
        $this->readSherds($nbt);
        $this->stored = null;
        $tag = $nbt->getCompoundTag("item");

        if($tag !== null){
            try{
                $item = ItemSerializer::deserialize($tag);
                $this->stored = $item->isNull() ? null : $item->setCount(min($item->getCount(), $item->getMaxStackSize()));
            }catch(NbtException){
            }
        }
    }

    public function writeData(CompoundTag $nbt) : void{
        $nbt->setTag("sherds", $this->writeSherds());

        if($this->stored !== null){
            $nbt->setTag("item", ItemSerializer::serialize($this->stored));
        }
    }

    public function onBreak(World $world) : array{
        $stored = $this->stored;
        $this->stored = null;
        return $stored === null ? [] : [$stored];
    }

    public function getDrops(array $drops) : array{
        foreach($drops as $index => $drop){
            if($drop->getId() === ItemIds::DECORATED_POT && $this->sherds !== self::DEFAULT_SHERDS){
                $pot = clone $drop;
                $pot->getExtraTags()->setTag("sherds", $this->writeSherds());
                $drops[$index] = $pot;
            }elseif($drop->getId() === ItemIds::BRICK && $drop->getCount() === self::SIDES){
                unset($drops[$index]);

                foreach($this->sherds as $sherd){
                    $drops[] = new Item($sherd);
                }
            }
        }

        return array_values($drops);
    }

    private function readSherds(CompoundTag $nbt) : void{
        $this->sherds = self::DEFAULT_SHERDS;
        $dictionary = Server::getInstance()->getItemTypeDictionary();

        foreach($nbt->getListTag("sherds")?->getValue() ?? [] as $side => $entry){
            if($side >= self::SIDES){
                break;
            }

            if($entry instanceof StringTag && preg_match('/^minecraft:\w+_pottery_sherd$/D', $entry->getValue()) === 1 &&
                $dictionary->getRuntimeId($entry->getValue()) !== null){
                $this->sherds[$side] = $entry->getValue();
            }
        }
    }

    private function writeSherds() : ListTag{
        return new ListTag(array_map(static fn(string $id) : StringTag => new StringTag($id), $this->sherds), Tag::TAG_STRING);
    }
}
