<?php

declare(strict_types=1);

namespace raspberry\network\mcpe;

use raspberry\entity\Entity;

use raspberry\inventory\TradeOffer;

use raspberry\nbt\tag\CompoundTag;
use raspberry\nbt\tag\ListTag;
use raspberry\nbt\tag\Tag;

use raspberry\network\mcpe\protocol\UpdateTradePacket;

use raspberry\player\Player;

class TradeWindow extends ContainerWindow{

    public const int MAX_OFFERS = 128;

    private Entity $merchant;

    private Player $player;

    private string $title;

    /** @var array<int, TradeOffer> */
    private array $offers = [];

    /**
     * @param list<TradeOffer> $offers
     */
    public function __construct(int $windowId, Entity $merchant, Player $player, string $title, array $offers){
        $position = $merchant->getPosition();
        parent::__construct($windowId, self::TYPE_TRADE, [[$position->getFloorX(), $position->getFloorY(), $position->getFloorZ()]],
            [], [], $player->moveUIItemsToInventory(...), null, $merchant);
        $this->merchant = $merchant;
        $this->player = $player;
        $this->title = $title;

        $networkId = $windowId << 8;
        foreach($offers as $offer){
            $this->offers[++$networkId] = $offer;
        }
    }

    public function getOffer(int $networkId) : ?TradeOffer{
        return $this->offers[$networkId] ?? null;
    }

    /**
     * @internal
     */
    public function createOffersPacket() : UpdateTradePacket{
        $recipes = new ListTag([], Tag::TAG_COMPOUND);

        foreach($this->offers as $id => $offer){
            $recipes->push($offer->toNetworkTag($id));
        }

        $tiers = new ListTag([], Tag::TAG_COMPOUND);
        foreach([0, 10, 70, 150, 250] as $tier => $experience){
            $tiers->push(new CompoundTag()->setInt((string) $tier, $experience));
        }

        $data = new CompoundTag()->setTag("Recipes", $recipes)->setTag("TierExpRequirements", $tiers);

        return new UpdateTradePacket($this->getWindowId(), self::TYPE_TRADE, 0, 0,
            $this->merchant->getId(), $this->player->getId(), $this->title, offers: $data);
    }
}