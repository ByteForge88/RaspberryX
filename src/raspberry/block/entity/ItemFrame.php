<?php

declare(strict_types=1);

namespace raspberry\block\entity;

use raspberry\block\BlockIds;
use raspberry\block\BlockProperties;

use raspberry\item\Item;
use raspberry\item\ItemIds;
use raspberry\item\ItemSerializer;

use raspberry\nbt\NbtException;
use raspberry\nbt\tag\CompoundTag;

use raspberry\world\GameRules;
use raspberry\world\World;

use function mt_rand;

class ItemFrame extends BlockEntity{

    public const string ID = "ItemFrame";
    public const string ID_GLOW = "GlowItemFrame";

    private ?Item $item = null;
    private int $rotation = 0;
    private float $dropChance = 1.0;

    private string $id;

    public function __construct(int $x, int $y, int $z, string $id = self::ID){
        $this->id = $id;

        parent::__construct($x, $y, $z);
    }

    public function getSaveId() : string{
        return $this->id;
    }

    public static function isFrame(string $name) : bool{
        return $name === BlockIds::FRAME || $name === BlockIds::GLOW_FRAME;
    }

    public function getItem() : ?Item{
        return $this->item === null ? null : clone $this->item;
    }

    public function getSignal() : int{
        return $this->item === null ? 0 : $this->rotation + 1;
    }

    public function setItem(?Item $item) : void{
        $this->item = $item === null || $item->isNull() ? null : (clone $item)->setCount(1);
        $this->rotation = 0;
        $this->setChanged();
    }

    public function rotateItem() : void{
        $this->rotation = ($this->rotation + 1) % 8;
        $this->setChanged();
    }

    public function sendUpdate(World $world) : void{
        [$x, $y, $z] = [$this->getX(), $this->getY(), $this->getZ()];
        $block = $world->getBlock($x, $y, $z);
        $map = $this->item?->getId() === ItemIds::FILLED_MAP;

        if(self::isFrame($block->getName()) && $block->getProperty(BlockProperties::ITEM_FRAME_MAP_BIT) !== $map){
            $world->setBlock($x, $y, $z, $block->withProperty(BlockProperties::ITEM_FRAME_MAP_BIT, $map));
        }

        $world->sendBlockEntity($this);
        $world->getRedstoneUpdater()->update($x, $y, $z);
    }

    public function readData(CompoundTag $nbt) : void{
        $tag = $nbt->getCompoundTag("Item");

        try{
            $item = $tag === null ? null : ItemSerializer::deserialize($tag);
        }catch(NbtException){
            $item = null;
        }

        $this->item = $item === null || $item->isNull() ? null : $item->setCount(1);
        $degrees = $nbt->getFloat("ItemRotation");
        $this->rotation = ($degrees === null ? ($nbt->getByte("ItemRotation") ?? 0) : (int) ($degrees / 45)) & 7;
        $this->dropChance = $nbt->getFloat("ItemDropChance", 1.0) ?? 1.0;
    }

    public function writeData(CompoundTag $nbt) : void{
        $nbt->setFloat("ItemRotation", $this->rotation * 45);
        $nbt->setFloat("ItemDropChance", $this->dropChance);

        if($this->item !== null){
            $nbt->setTag("Item", ItemSerializer::serialize($this->item));
        }
    }

    public function popItem() : ?Item{
        $item = $this->item;
        $this->setItem(null);

        return $item !== null && ($this->dropChance >= 1.0 || mt_rand(1, 1000000) <= $this->dropChance * 1000000) ? $item : null;
    }

    public function onBreak(World $world) : array{
        $item = $this->popItem();
        return $item === null || !$world->getGameRules()->getBool(GameRules::DO_TILE_DROPS) ? [] : [$item];
    }
}