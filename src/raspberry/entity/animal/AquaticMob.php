<?php

declare(strict_types=1);

namespace raspberry\entity\animal;

use raspberry\entity\Mob;
use raspberry\entity\ai\Behavior;
use raspberry\entity\damage\DamageSource;

use raspberry\item\AquaticBucket;
use raspberry\item\Item;

use raspberry\nbt\tag\CompoundTag;

use raspberry\network\mcpe\protocol\types\EntityMetadata;

use raspberry\player\Player;

use function is_finite;
use function max;
use function min;
use function mt_rand;

abstract class AquaticMob extends Mob{

    protected const ?string DROP = null;
    protected const int MAX_VARIANT = 0;
    protected const ?int DRY_LIMIT = 300;
    protected const float DRY_DAMAGE = 2.0;

    protected int $variant = 0;
    private int $dryTicks = 0;
    private bool $fromBucket = false;

    protected function getAiFlags() : int{
        return self::AI_AQUATIC;
    }

    public function getBehaviors() : array{
        return [Behavior::swimWander(3, 1.0)];
    }

    protected function getDrops(int $looting) : array{
        return static::DROP === null ? [] : [new Item(static::DROP)];
    }

    public function getXpReward() : int{
        return mt_rand(1, 3);
    }

    public function canBreatheUnderwater() : bool{
        return true;
    }

    protected function isHydrated() : bool{
        return $this->isInWater();
    }

    protected function tickAir() : void{
        $limit = static::DRY_LIMIT;

        if($limit === null){
            parent::tickAir();
            return;
        }

        if($this->isHydrated()){
            $this->dryTicks = 0;
        }elseif(++$this->dryTicks >= $limit + 20){
            $this->dryTicks = $limit;
            $this->damage(new DamageSource(DamageSource::CAUSE_SUFFOCATION, static::DRY_DAMAGE));
        }
    }

    public function getInteractText(Player $player) : string{
        return AquaticBucket::canCapture($this, $player->getInventory()->getItemInHand()) ? "action.interact.use" : parent::getInteractText($player);
    }

    public function onInteract(Player $player) : bool{
        return AquaticBucket::capture($player, $this) || parent::onInteract($player);
    }

    public function createMetadata() : EntityMetadata{
        $metadata = parent::createMetadata();
        $metadata->setInt(EntityMetadata::KEY_VARIANT, $this->variant);
        return $metadata;
    }

    public function writeBucketData(CompoundTag $tag) : void{
        $tag->setInt("Variant", $this->variant);
    }

    public function readBucketData(CompoundTag $tag, bool $fromItem = true) : void{
        $this->variant = max(0, min(static::MAX_VARIANT, $tag->getInt("Variant", $fromItem ? 0 : $this->variant)));
    }

    /**
     * @internal
     * @return list<string>
     */
    public function getBucketDefinitions() : array{
        return [$this->getNetworkTypeId()];
    }

    public function setFromBucket() : void{
        $this->fromBucket = true;
        $this->world->getMobEngine()->update($this);
        $this->sendMetadata();
    }

    public function isFromBucket() : bool{
        return $this->fromBucket;
    }

    public function save() : ?CompoundTag{
        $tag = parent::save();

        if($tag !== null){
            $this->writeBucketData($tag);
            $tag->setByte("FromBucket", $this->fromBucket ? 1 : 0)->setInt("DryTicks", $this->dryTicks);
        }

        return $tag;
    }

    public function load(CompoundTag $tag) : void{
        parent::load($tag);
        $this->readBucketData($tag, false);

        $health = $tag->getFloat("Health", $this->maxHealth);
        $this->health = is_finite($health) && $health > 0 ? min($health, $this->maxHealth) : $this->maxHealth;

        $this->fromBucket = $tag->getByte("FromBucket", 0) !== 0;
        $this->dryTicks = max(0, min((static::DRY_LIMIT ?? 0) + 20, $tag->getInt("DryTicks", 0)));
        $this->world->getMobEngine()->update($this);
    }
}