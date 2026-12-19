<?php

declare(strict_types=1);

namespace raspberry\item;

use raspberry\entity\EntityIds;
use raspberry\entity\Mob;
use raspberry\entity\animal\AquaticMob;
use raspberry\entity\animal\Axolotl;
use raspberry\entity\animal\Cod;
use raspberry\entity\animal\Pufferfish;
use raspberry\entity\animal\Salmon;
use raspberry\entity\animal\Tadpole;
use raspberry\entity\animal\TropicalFish;

use raspberry\math\Vector3;

use raspberry\nbt\tag\CompoundTag;
use raspberry\nbt\tag\ListTag;
use raspberry\nbt\tag\StringTag;
use raspberry\nbt\tag\Tag;

use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use raspberry\player\Player;

use raspberry\world\World;

use function array_map;
use function is_finite;

class AquaticBucket{

    private const array MOBS = [
        ItemIds::COD_BUCKET => [EntityIds::COD, Cod::class],
        ItemIds::SALMON_BUCKET => [EntityIds::SALMON, Salmon::class],
        ItemIds::PUFFERFISH_BUCKET => [EntityIds::PUFFERFISH, Pufferfish::class],
        ItemIds::TROPICAL_FISH_BUCKET => [EntityIds::TROPICALFISH, TropicalFish::class],
        ItemIds::AXOLOTL_BUCKET => [EntityIds::AXOLOTL, Axolotl::class],
        ItemIds::TADPOLE_BUCKET => [EntityIds::TADPOLE, Tadpole::class]
    ];

    /** @var array<string, string>|null */
    private static ?array $items = null;

    private function __construct(){
    }

    public static function isBucket(string $id) : bool{
        return isset(self::MOBS[$id]);
    }

    public static function canCapture(AquaticMob $mob, Item $held) : bool{
        if($held->getId() !== ItemIds::WATER_BUCKET){
            return false;
        }

        if(self::$items === null){
            self::$items = [];

            foreach(self::MOBS as $bucket => [$id]){
                self::$items[$id] = $bucket;
            }
        }

        return isset(self::$items[$mob->getNetworkTypeId()]);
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

        $definitions = array_map(static fn(string $name) : StringTag => new StringTag("+" . $name), $mob->getBucketDefinitions());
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

    public static function release(World $world, int $x, int $y, int $z, Item $item) : void{
        $species = self::MOBS[$item->getId()] ?? null;

        if($species === null){
            return;
        }

        [$id, $class] = $species;
        $mob = new $class($world, new Vector3($x + 0.5, $y, $z + 0.5));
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