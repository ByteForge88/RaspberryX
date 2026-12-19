<?php

declare(strict_types=1);

namespace raspberry\entity\animal;

use raspberry\entity\EntityFactory;
use raspberry\entity\EntityIds;
use raspberry\entity\Mob;
use raspberry\entity\ai\Behavior;
use raspberry\entity\damage\DamageSource;

use raspberry\item\AquaticBucket;
use raspberry\item\Item;
use raspberry\item\ItemIds;

use raspberry\math\Vector3;

use raspberry\nbt\tag\CompoundTag;
use raspberry\nbt\tag\StringTag;

use raspberry\network\mcpe\protocol\types\EntityMetadata;

use raspberry\player\Player;

use raspberry\world\World;
use raspberry\world\biome\BiomeTags;

use InvalidArgumentException;

use function is_finite;
use function max;
use function min;
use function mt_rand;

class AquaticMob extends Mob{

    private const array TYPES = [
        EntityIds::COD => [0.5, 0.3, 3.0, 0.10, ItemIds::COD],
        EntityIds::SALMON => [0.5, 0.5, 3.0, 0.12, ItemIds::SALMON],
        EntityIds::PUFFERFISH => [0.8, 0.8, 3.0, 0.13, ItemIds::PUFFERFISH],
        EntityIds::TROPICALFISH => [0.4, 0.4, 3.0, 0.12, ItemIds::TROPICAL_FISH],
        EntityIds::AXOLOTL => [0.75, 0.42, 14.0, 0.20, null],
        EntityIds::TADPOLE => [0.8, 0.6, 6.0, 0.10, null],
        EntityIds::FROG => [0.5, 0.55, 10.0, 0.10, null]
    ];

    private const int GROWTH_TICKS = 24000;
    private const int AXOLOTL_DRY_TICKS = 6000;

    private string $type;
    private int $variant = 0;
    private int $markVariant = 0;
    private int $color = 0;
    private int $color2 = 0;
    private float $salmonScale = 1.0;
    private int $age = 0;
    private int $dryTicks = 0;
    private bool $growthPaused = false;
    private bool $fromBucket = false;

    public function __construct(World $world, Vector3 $position, float $yaw, string $type){
        if(!isset(self::TYPES[$type])){
            throw new InvalidArgumentException("Unknown aquatic mob {$type}");
        }

        $this->type = $type;

        if($type === EntityIds::SALMON){
            $size = mt_rand(1, 95);
            $this->salmonScale = $size <= 30 ? 0.5 : ($size <= 80 ? 1.0 : 1.5);
        }elseif($type === EntityIds::TROPICALFISH){
            $this->variant = mt_rand(0, 1);
            $this->markVariant = mt_rand(0, 5);
            $this->color = mt_rand(0, 15);
            $this->color2 = mt_rand(0, 15);
        }elseif($type === EntityIds::AXOLOTL){
            $this->variant = mt_rand(0, 3);
        }elseif($type === EntityIds::TADPOLE){
            $this->age = -self::GROWTH_TICKS;
            $this->baby = true;
        }elseif($type === EntityIds::FROG){
            $biome = $world->getBiome($position->getFloorX(), $position->getFloorY(), $position->getFloorZ());
            $this->variant = match(true){
                $biome->hasTag(BiomeTags::SPAWNS_COLD_VARIANT_FROGS) => 1,
                $biome->hasTag(BiomeTags::SPAWNS_WARM_VARIANT_FROGS) => 2,
                default => 0
            };
        }

        parent::__construct($world, $position, $yaw);
    }

    public function getNetworkTypeId() : string{
        return $this->type;
    }

    protected function getBaseWidth() : float{
        return self::TYPES[$this->type][0];
    }

    protected function getBaseHeight() : float{
        return self::TYPES[$this->type][1];
    }

    protected function getDefaultMaxHealth() : float{
        return self::TYPES[$this->type][2];
    }

    protected function getDefaultMovementSpeed() : float{
        return self::TYPES[$this->type][3];
    }

    public function getScale() : float{
        return match($this->type){
            EntityIds::SALMON => $this->salmonScale,
            EntityIds::PUFFERFISH => 1.2,
            EntityIds::TROPICALFISH => 1.3,
            EntityIds::TADPOLE => 1.0,
            default => parent::getScale()
        };
    }

    public function setBaby(bool $baby) : void{
        if($this->type === EntityIds::AXOLOTL){
            $this->age = $baby ? ($this->age < 0 ? $this->age : -self::GROWTH_TICKS) : 0;
        }

        parent::setBaby($baby);
    }

    protected function getAiFlags() : int{
        return self::AI_AQUATIC;
    }

    public function getBehaviors() : array{
        $swim = Behavior::swimWander(3, 1.0);

        return $this->type === EntityIds::AXOLOTL || $this->type === EntityIds::FROG ?
            [$swim, Behavior::randomStroll(5, 0.6)] : [$swim];
    }

    protected function getDrops(int $looting) : array{
        $drop = self::TYPES[$this->type][4];

        return $drop === null ? [] : [new Item($drop)];
    }

    public function getXpReward() : int{
        return $this->type === EntityIds::TADPOLE ? 0 : mt_rand(1, 3);
    }

    public function canBreatheUnderwater() : bool{
        return true;
    }

    protected function tickAir() : void{
        if($this->type === EntityIds::FROG){
            parent::tickAir();
            return;
        }

        if($this->isInWater() || ($this->type === EntityIds::AXOLOTL &&
            $this->world->isRainingAt($this->position->getFloorX(), $this->position->getFloorY(), $this->position->getFloorZ()))){
            $this->dryTicks = 0;
            return;
        }

        $limit = match($this->type){
            EntityIds::AXOLOTL => self::AXOLOTL_DRY_TICKS,
            EntityIds::TADPOLE => 160,
            default => 300
        };

        if(++$this->dryTicks >= $limit + 20){
            $this->dryTicks = $limit;
            $this->damage(new DamageSource(DamageSource::CAUSE_SUFFOCATION, $this->type === EntityIds::AXOLOTL ? 1.0 : 2.0));
        }
    }

    public function tick(int $currentTick) : void{
        parent::tick($currentTick);

        if($this->closed || !$this->isAlive() || $this->growthPaused || $this->age >= 0 || ++$this->age !== 0){
            return;
        }

        if($this->type === EntityIds::TADPOLE){
            $frog = EntityFactory::create(EntityIds::FROG, $this->world, $this->position, $this->yaw);
            $frog?->setNameTag($this->getNameTag(), $this->isNameTagVisible());
            $this->close();
        }elseif($this->type === EntityIds::AXOLOTL){
            $this->setBaby(false);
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

        if($this->type === EntityIds::TROPICALFISH){
            $metadata->setInt(EntityMetadata::KEY_MARK_VARIANT, $this->markVariant);
            $metadata->setByte(EntityMetadata::KEY_COLOR_INDEX, $this->color);
            $metadata->setByte(EntityMetadata::KEY_COLOR_TWO_INDEX, $this->color2);
        }

        return $metadata;
    }

    /**
     * Writes the variant, color and growth data shared with Bedrock bucket item tags.
     */
    public function writeBucketData(CompoundTag $tag) : void{
        $tag->setInt("Variant", $this->variant);

        if($this->type === EntityIds::TROPICALFISH){
            $tag->setInt("MarkVariant", $this->markVariant)->setByte("Color", $this->color)->setByte("Color2", $this->color2);
        }

        if($this->type === EntityIds::AXOLOTL || $this->type === EntityIds::TADPOLE){
            $tag->setInt("Age", $this->age)->setByte("IsBaby", $this->baby ? 1 : 0)->setByte("GrowthPaused", $this->growthPaused ? 1 : 0);
        }

        if($this->type === EntityIds::SALMON){
            $tag->setFloat("SizeScale", $this->salmonScale);
        }
    }

    public function readBucketData(CompoundTag $tag, bool $fromItem = true) : void{
        $variantCount = match($this->type){
            EntityIds::AXOLOTL => 5,
            EntityIds::PUFFERFISH, EntityIds::FROG => 3,
            EntityIds::TROPICALFISH => 2,
            default => 1
        };

        $this->variant = max(0, min($variantCount - 1, $tag->getInt("Variant", $fromItem ? 0 : $this->variant)));
        $this->markVariant = max(0, min(5, $tag->getInt("MarkVariant", 0)));
        $this->color = max(0, min(15, $tag->getByte("Color", 0)));
        $this->color2 = max(0, min(15, $tag->getByte("Color2", 0)));

        if($this->type === EntityIds::SALMON){
            $size = $tag->getFloat("SizeScale");

            foreach($tag->getListTag("definitions")?->getValue() ?? [] as $definition){
                if(!$definition instanceof StringTag){
                    continue;
                }

                $size = match($definition->getValue()){
                    "+scale_small" => 0.5,
                    "+scale_normal" => 1.0,
                    "+scale_large" => 1.5,
                    default => $size
                };
            }

            $this->salmonScale = match($size){
                0.5, 1.0, 1.5 => $size,
                default => $fromItem ? 1.0 : $this->salmonScale
            };
        }

        if($this->type === EntityIds::AXOLOTL || $this->type === EntityIds::TADPOLE){
            $baby = $tag->getByte("IsBaby");

            if($baby === null && $this->type === EntityIds::AXOLOTL){
                foreach($tag->getListTag("definitions")?->getValue() ?? [] as $definition){
                    if($definition instanceof StringTag){
                        $baby = match($definition->getValue()){
                            "+axolotl_baby" => 1,
                            "-axolotl_baby", "+axolotl_adult" => 0,
                            default => $baby
                        };
                    }
                }
            }

            $initialAge = $this->type === EntityIds::TADPOLE || $baby === 1 ? -self::GROWTH_TICKS : 0;
            $this->age = max(-self::GROWTH_TICKS, min(0, $tag->getInt("Age", $initialAge)));
            $this->baby = $this->type === EntityIds::TADPOLE || $this->age < 0 || $baby === 1;

            if($this->baby && $this->age === 0){
                $this->age = -1;
            }

            $this->growthPaused = $tag->getByte("GrowthPaused", 0) !== 0;
        }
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
        $this->dryTicks = max(0, min(self::AXOLOTL_DRY_TICKS + 20, $tag->getInt("DryTicks", 0)));
        $this->world->getMobEngine()->update($this);
    }
}