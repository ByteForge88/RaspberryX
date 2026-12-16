<?php

declare(strict_types=1);

namespace raspberry\block;

use raspberry\Server;

use raspberry\item\Item;
use raspberry\item\ItemIds;

use raspberry\event\player\PlayerBucketEmptyEvent;
use raspberry\event\player\PlayerBucketFillEvent;

use raspberry\math\Facing;
use raspberry\math\Vector3;

use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use raspberry\player\Player;

use raspberry\world\Dimension;
use raspberry\world\GameRules;
use raspberry\world\World;
use raspberry\world\liquid\LiquidEngine;

use function in_array;
use function str_starts_with;

class Buckets{

    private const array FILLED = [
        ItemIds::WATER_BUCKET => [BlockIds::WATER, LevelSoundEvent::BUCKET_EMPTY_WATER],
        ItemIds::LAVA_BUCKET => [BlockIds::LAVA, LevelSoundEvent::BUCKET_EMPTY_LAVA],
        ItemIds::POWDER_SNOW_BUCKET => [BlockIds::POWDER_SNOW, LevelSoundEvent::BUCKET_EMPTY_POWDER_SNOW],
        ItemIds::COD_BUCKET => [BlockIds::WATER, LevelSoundEvent::BUCKET_EMPTY_FISH],
        ItemIds::SALMON_BUCKET => [BlockIds::WATER, LevelSoundEvent::BUCKET_EMPTY_FISH],
        ItemIds::PUFFERFISH_BUCKET => [BlockIds::WATER, LevelSoundEvent::BUCKET_EMPTY_FISH],
        ItemIds::TROPICAL_FISH_BUCKET => [BlockIds::WATER, LevelSoundEvent::BUCKET_EMPTY_FISH],
        ItemIds::AXOLOTL_BUCKET => [BlockIds::WATER, LevelSoundEvent::BUCKET_EMPTY_FISH],
        ItemIds::TADPOLE_BUCKET => [BlockIds::WATER, LevelSoundEvent::BUCKET_EMPTY_FISH]
    ];

    private const array AQUATIC_BLOCKS = [BlockIds::KELP, BlockIds::SEAGRASS, BlockIds::BUBBLE_COLUMN];

    private function __construct(){
    }

    public static function isBucket(string $id) : bool{
        return $id === ItemIds::BUCKET || isset(self::FILLED[$id]);
    }

    public static function use(Player $player, int $x, int $y, int $z, int $face, BlockState $clicked, Item $held) : bool{
        $world = $player->getWorld();

        if($held->getId() === ItemIds::BUCKET){
            $waterlogged = LiquidEngine::isWaterSource($world->getSecondaryBlock($x, $y, $z));

            [$filled, $sound] = match(true){
                $waterlogged || self::isWaterSource($clicked) => [ItemIds::WATER_BUCKET, LevelSoundEvent::BUCKET_FILL_WATER],
                self::isSource($clicked, BlockIds::LAVA, BlockIds::FLOWING_LAVA) => [ItemIds::LAVA_BUCKET, LevelSoundEvent::BUCKET_FILL_LAVA],
                $clicked->getName() === BlockIds::POWDER_SNOW => [ItemIds::POWDER_SNOW_BUCKET, LevelSoundEvent::BUCKET_FILL_POWDER_SNOW],
                default => [null, null]
            };

            if($filled === null){
                return false;
            }

            $event = new PlayerBucketFillEvent($player, $clicked, new Vector3($x, $y, $z), $held, new Item($filled));
            $event->call();

            if($event->isCancelled()){
                return false;
            }

            self::drain($world, $x, $y, $z, $clicked, $waterlogged);

            self::playSound($world, $sound, $x, $y, $z);
            self::exchange($player, $held, $event->getResult());
            return true;
        }

        [$liquid, $sound] = self::FILLED[$held->getId()];
        $waterBucket = $held->getId() === ItemIds::WATER_BUCKET;
        $waterlog = $waterBucket && self::canFillBlock($world, $x, $y, $z, $clicked);

        if(!$waterlog && (!LiquidEngine::canReplace($clicked) || ($waterBucket && $clicked->getName() === BlockIds::REDSTONE_WIRE))){
            [$dx, $dy, $dz] = Facing::offset($face);
            [$x, $y, $z] = [$x + $dx, $y + $dy, $z + $dz];

            if($y < $world->getMinY() || $y > $world->getMaxY() || !$world->isChunkLoaded($x >> 4, $z >> 4)){
                return false;
            }

            $clicked = $world->getBlock($x, $y, $z);
            $waterlog = $waterBucket && self::canFillBlock($world, $x, $y, $z, $clicked);

            if(!$waterlog && !LiquidEngine::canReplace($clicked)){
                return false;
            }
        }

        $event = new PlayerBucketEmptyEvent($player, $clicked, new Vector3($x, $y, $z), $held, new Item(ItemIds::BUCKET));
        $event->call();

        if($event->isCancelled()){
            return false;
        }

        if($liquid === BlockIds::WATER && self::evaporateWater($world, $x, $y, $z)){
            self::exchange($player, $held, $event->getResult());
            return true;
        }

        $state = Server::getInstance()->getBlockStateRegistry()->getDefaultState($liquid);

        if($waterlog){
            $world->setSecondaryBlock($x, $y, $z, $state);
        }else{
            if($world->getGameRules()->getBool(GameRules::DO_TILE_DROPS) && !str_starts_with($clicked->getName(), "minecraft:flowing_") &&
                $clicked->getName() !== BlockIds::AIR && $clicked->getName() !== BlockIds::WATER && $clicked->getName() !== BlockIds::LAVA){
                $drops = LiquidEngine::isWater($state) ? BlockLoot::getWaterDrops($clicked) : BlockBreakInfo::get($clicked->getName())->getDrops($clicked, Item::air());

                foreach($drops as $item){
                    $world->dropItem(new Vector3($x + 0.5, $y + 0.5, $z + 0.5), $item);
                }
            }

            $world->setBlock($x, $y, $z, $state);
        }

        self::playSound($world, $sound, $x, $y, $z);
        self::exchange($player, $held, $event->getResult());
        return true;
    }

    /**
     * Applies the Nether fizz after a water bucket has found a valid target.
     */
    public static function evaporateWater(World $world, int $x, int $y, int $z) : bool{
        if($world->getDimension() !== Dimension::NETHER){
            return false;
        }

        self::playSound($world, LevelSoundEvent::FIZZ, $x, $y, $z);
        return true;
    }

    public static function canFillBlock(World $world, int $x, int $y, int $z, BlockState $block) : bool{
        if(!LiquidEngine::canWaterlog($block)){
            return false;
        }

        $secondary = $world->getSecondaryBlock($x, $y, $z);
        return $secondary->getName() === BlockIds::AIR || LiquidEngine::isWater($secondary);
    }

    public static function isWaterSource(BlockState $block) : bool{
        return LiquidEngine::isWaterSource($block) || in_array($block->getName(), self::AQUATIC_BLOCKS, true);
    }

    /**
     * Removes the collected liquid and handles aquatic blocks that depend on it.
     */
    public static function drain(World $world, int $x, int $y, int $z, BlockState $block, bool $waterlogged) : void{
        $registry = Server::getInstance()->getBlockStateRegistry();
        $air = $registry->getDefaultState(BlockIds::AIR);
        $name = $block->getName();

        if($waterlogged){
            $world->setSecondaryBlock($x, $y, $z, $air);

            if(!in_array($name, self::AQUATIC_BLOCKS, true)){
                return;
            }
        }

        if($name === BlockIds::SEAGRASS){
            $part = $block->getProperty(BlockProperties::SEA_GRASS_TYPE);
            $otherY = match($part){
                "double_top" => $y - 1,
                "double_bot" => $y + 1,
                default => null
            };

            if($otherY !== null && $otherY >= $world->getMinY() && $otherY <= $world->getMaxY()){
                $other = $world->getBlock($x, $otherY, $z);

                if($other->getName() === BlockIds::SEAGRASS &&
                    $other->getProperty(BlockProperties::SEA_GRASS_TYPE) === ($part === "double_top" ? "double_bot" : "double_top")){
                    $world->setBlock($x, $otherY, $z, $registry->getDefaultState(BlockIds::WATER));
                }
            }
        }

        $world->setBlock($x, $y, $z, $air);

        if($name === BlockIds::KELP && $world->getGameRules()->getBool(GameRules::DO_TILE_DROPS)){
            $world->dropItem(new Vector3($x + 0.5, $y + 0.5, $z + 0.5), new Item(ItemIds::KELP));
        }
    }

    public static function isSource(BlockState $block, string $still, string $flowing) : bool{
        $name = $block->getName();
        return ($name === $still || $name === $flowing) && $block->getProperty(BlockProperties::LIQUID_DEPTH) === 0;
    }

    private static function playSound(World $world, string $sound, int $x, int $y, int $z) : void{
        $world->broadcastPacket($x, $z, LevelSoundEventPacket::create($sound, $x + 0.5, $y + 0.5, $z + 0.5));
    }

    private static function exchange(Player $player, Item $held, Item $result) : void{
        $inventory = $player->getInventory();

        if($player->getGameMode()->hasInstantBuild()){
            if($result->getId() !== ItemIds::BUCKET && $inventory->countMatching(fn(Item $item) : bool => $item->canStackWith($result)) === 0){
                self::give($player, $result);
            }

            return;
        }

        if($held->getCount() > 1){
            $inventory->setItemInHand((clone $held)->setCount($held->getCount() - 1));
            self::give($player, $result);
        }else{
            $inventory->setItemInHand($result);
        }
    }

    private static function give(Player $player, Item $item) : void{
        foreach($player->getInventory()->addItem($item) as $left){
            $player->dropItem($left);
        }
    }
}