<?php

declare(strict_types=1);

namespace raspberry\inventory;

use raspberry\item\Item;
use raspberry\item\ItemSerializer;

use raspberry\nbt\tag\CompoundTag;

use InvalidArgumentException;

class TradeOffer{

    private Item $firstCost;

    private ?Item $secondCost;

    private Item $result;

    private int $maxUses;

    private int $uses;

    public function __construct(Item $firstCost, Item $result, ?Item $secondCost = null, int $maxUses = 0, int $uses = 0){
        foreach([$firstCost, $result, $secondCost] as $item){
            if($item !== null && ($item->isNull() || $item->getCount() > $item->getMaxStackSize())){
                throw new InvalidArgumentException("Trade items must be non-empty stacks");
            }
        }

        if($maxUses < 0 || $maxUses > 0x7fffffff || $uses < 0 || $uses > $maxUses){
            throw new InvalidArgumentException("Invalid trade stock");
        }

        $this->firstCost = clone $firstCost;
        $this->secondCost = $secondCost === null ? null : clone $secondCost;
        $this->result = clone $result;
        $this->maxUses = $maxUses;
        $this->uses = $uses;
    }

    public function getFirstCost() : Item{
        return clone $this->firstCost;
    }

    public function getSecondCost() : ?Item{
        return $this->secondCost === null ? null : clone $this->secondCost;
    }

    public function getResult() : Item{
        return clone $this->result;
    }

    public function getUses() : int{
        return $this->uses;
    }

    public function restock() : void{
        $this->uses = 0;
    }

    public function canTrade(int $times) : bool{
        return $times > 0 && ($this->maxUses === 0 || $times <= $this->maxUses - $this->uses);
    }

    /**
     * @internal
     */
    public function recordTrade(int $times) : bool{
        if(!$this->canTrade($times)){
            return false;
        }

        if($this->maxUses !== 0){
            $this->uses += $times;
        }

        return true;
    }

    /**
     * @internal
     */
    public function toNetworkTag(int $networkId) : CompoundTag{
        $tag = new CompoundTag()
            ->setTag("buyA", ItemSerializer::serialize($this->firstCost))
            ->setTag("sell", ItemSerializer::serialize($this->result))
            ->setInt("buyCountA", $this->firstCost->getCount())
            ->setInt("buyCountB", $this->secondCost?->getCount() ?? 0)
            ->setInt("demand", 0)
            ->setInt("netId", $networkId)
            ->setInt("uses", $this->uses)
            ->setInt("maxUses", $this->maxUses === 0 ? 0x7fffffff : $this->maxUses)
            ->setFloat("priceMultiplierA", 0.0)
            ->setFloat("priceMultiplierB", 0.0)
            ->setByte("rewardExp", 0)
            ->setInt("traderExp", 0)
            ->setInt("tier", 0);

        return $tag->setTag("buyB", $this->secondCost === null ? new CompoundTag() : ItemSerializer::serialize($this->secondCost));
    }
}