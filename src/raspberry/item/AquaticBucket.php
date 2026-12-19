<?php

declare(strict_types=1);

namespace raspberry\item;

use raspberry\entity\EntityIds;
use raspberry\entity\Mob;
use raspberry\entity\animal\AquaticMob;

use raspberry\math\Vector3;

use raspberry\nbt\tag\CompoundTag;
use raspberry\nbt\tag\ListTag;
use raspberry\nbt\tag\StringTag;
use raspberry\nbt\tag\Tag;

use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use raspberry\player\Player;

use raspberry\world\World;

use function array_flip;
use function array_map;
use function is_finite;

class AquaticBucket{

    private const array MOBS = [
        ItemIds::COD_BUCKET => EntityIds::COD,
        ItemIds::SALMON_BUCKET => EntityIds::SALMON,
        ItemIds::PUFFERFISH_BUCKET => EntityIds::PUFFERFISH,
        ItemIds::TROPICAL_FISH_BUCKET => EntityIds::TROPICALFISH,
        ItemIds::AXOLOTL_BUCKET => EntityIds::AXOLOTL,
        ItemIds::TADPOLE_BUCKET => EntityIds::TADPOLE
    ];

    private const array COLORS = [
        "white", "orange", "magenta", "lightblue", "yellow", "lightgreen", "pink", "gray",
        "silver", "cyan", "purple", "blue", "brown", "green", "red", "black"
    ];

    /** @var array<string, string>|null */
    private static ?array $items = null;

    private function __construct(){
    }

    public static function isBucket(string $id) : bool{
        return isset(self::MOBS[$id]);
    }

    public static function canCapture(AquaticMob $mob, Item $held) : bool{
        $items = self::$items ??= array_flip(self::MOBS);
        return $held->getId() === ItemIds::WATER_BUCKET && isset($items[$mob->getNetworkTypeId()]);
    }

    public static function capture(Player $player, AquaticMob $mob) : bool{
        $inventory = $player->getInventory();
        $held = $inventory->getItemInHand();

        if(!self::canCapture($mob, $held) || $player->isDead() || !$player->getGameMode()->allowsInteraction() ||
            !$mob->isAlive() || $mob->isClosed() || $player->getWorld() !== $mob->getWorld() ||
            $mob->distanceToBox($player->getEyePosition()) > Mob::INTERACT_REACH){
            return false;
        }

        $id = $mob->getNetworkTypeId();
        $item = new Item(self::$items[$id]);
        $tag = $item->getExtraTags()->setString("identifier", $id);
        $mob->writeBucketData($tag);

        if($mob->getNameTag() !== ""){
            $tag->setString("CustomName", $mob->getNameTag())->setByte("AppendCustomName", 1)->setByte("CustomNameVisible", 0);
        }

        $tag->setTag("Attributes", new ListTag([
            new CompoundTag()->setString("Name", "minecraft:health")->setFloat("Base", $mob->getMaxHealth())
                ->setFloat("DefaultMax", $mob->getMaxHealth())->setFloat("DefaultMin", 0.0)->setFloat("Current", $mob->getHealth())
        ], Tag::TAG_COMPOUND));

        $definitions = array_map(static fn(string $name) : StringTag => new StringTag("+" . $name), self::definitions($mob, $tag));
        $tag->setTag("definitions", new ListTag($definitions, Tag::TAG_STRING));

        $position = $mob->getPosition();
        $world = $mob->getWorld();
        $inventory->setItemInHand($item);
        $mob->close();
        $world->broadcastPacket($position->getFloorX(), $position->getFloorZ(), LevelSoundEventPacket::create(
            LevelSoundEvent::BUCKET_FILL_FISH, $position->x, $position->y, $position->z
        ));
        return true;
    }

    /**
     * @return list<string>
     */
    private static function definitions(AquaticMob $mob, CompoundTag $tag) : array{
        $type = $mob->getNetworkTypeId();
        $variant = $tag->getInt("Variant", 0);

        return match($type){
            EntityIds::SALMON => [$type, match($mob->getScale()){
                0.5 => "scale_small",
                1.5 => "scale_large",
                default => "scale_normal"
            }],
            EntityIds::PUFFERFISH => [$type, "minecraft:" . (["normal_puff", "half_puff_primary", "full_puff"][$variant] ?? "normal_puff")],
            EntityIds::TROPICALFISH => [
                $type,
                "minecraft:tropicalfish_variant_" . ($variant === 0 ? "a" : "b"),
                "minecraft:tropicalfish_variant_pattern_" . ($tag->getInt("MarkVariant", 0) + 1),
                "minecraft:tropicalfish_base_" . self::COLORS[$tag->getByte("Color", 0)],
                "minecraft:tropicalfish_pattern_" . self::COLORS[$tag->getByte("Color2", 0)]
            ],
            EntityIds::AXOLOTL => [
                $type,
                $mob->isBaby() ? "axolotl_baby" : "axolotl_adult",
                "axolotl_in_water",
                "axolotl_" . (["lucy", "cyan", "gold", "wild", "blue"][$variant] ?? "lucy")
            ],
            default => [$type]
        };
    }

    public static function release(World $world, int $x, int $y, int $z, Item $item) : void{
        $id = self::MOBS[$item->getId()] ?? null;

        if($id === null){
            return;
        }

        $mob = new AquaticMob($world, new Vector3($x + 0.5, $y, $z + 0.5), 0.0, $id);
        $tag = $item->getExtraTags();

        if($tag->getString("identifier") === $id){
            $mob->readBucketData($tag);

            foreach($tag->getListTag("Attributes")?->getValue() ?? [] as $attribute){
                if($attribute instanceof CompoundTag && $attribute->getString("Name") === "minecraft:health"){
                    $health = $attribute->getFloat("Current");

                    if($health !== null && is_finite($health) && $health > 0){
                        $mob->setHealth($health);
                    }

                    break;
                }
            }

            $name = $tag->getString("CustomName", "") ?? "";
            $mob->setNameTag($name);
        }

        $mob->setFromBucket();
    }
}