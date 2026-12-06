<?php

declare(strict_types=1);

namespace raspberry\block;

use raspberry\Server;

use raspberry\math\Facing;

use raspberry\world\World;
use raspberry\world\liquid\LiquidEngine;

use JsonException;

use function in_array;
use function preg_match;
use function substr;

class Coral{

    private const string COLORS = '(brain|bubble|fire|horn|tube)';

    private const int DRY_DELAY = 5;

    private const int CHUNK_WAIT = 20;

    private function __construct(){
    }

    public static function canWaterlog(string $name) : bool{
        return preg_match('/^minecraft:(dead_)?' . self::COLORS . '_coral(_fan|_wall_fan)?$/D', $name) === 1;
    }

    public static function isLivingPlant(string $name) : bool{
        return preg_match('/^minecraft:' . self::COLORS . '_coral$/D', $name) === 1;
    }

    public static function isLivingFan(string $name) : bool{
        return preg_match('/^minecraft:' . self::COLORS . '_coral(_wall)?_fan$/D', $name) === 1;
    }

    public static function isLivingBlock(string $name) : bool{
        return preg_match('/^minecraft:' . self::COLORS . '_coral_block$/D', $name) === 1;
    }

    public static function dead(BlockState $block) : BlockState{
        return Server::getInstance()->getBlockStateRegistry()->get("minecraft:dead_" . substr($block->getName(), 10), $block->getProperties());
    }

    public static function scheduleDrying(World $world, int $x, int $y, int $z, BlockState $block) : void{
        if(self::isLivingPlant($block->getName()) && !LiquidEngine::isWater($world->getSecondaryBlock($x, $y, $z))){
            $world->getBlockTicker()->schedule($x, $y, $z, self::DRY_DELAY);
        }
    }

    public static function onWaterRemoved(World $world, int $x, int $y, int $z, BlockState $block) : void{
        self::scheduleDrying($world, $x, $y, $z, $block);

        foreach(Facing::ALL as $face){
            [$dx, $dy, $dz] = Facing::offset($face);
            [$nx, $ny, $nz] = [$x + $dx, $y + $dy, $z + $dz];
            $chunk = $world->getChunk($nx >> 4, $nz >> 4);

            if($chunk !== null && $ny >= $world->getMinY() && $ny <= $world->getMaxY()){
                self::scheduleDrying($world, $nx, $ny, $nz, $chunk->getBlock($nx & 15, $ny, $nz & 15));
            }
        }
    }

    /**
     * @throws JsonException
     */
    public static function tick(World $world, int $x, int $y, int $z, BlockState $block) : void{
        if(LiquidEngine::isWater($world->getSecondaryBlock($x, $y, $z))){
            return;
        }

        $missing = false;

        foreach(Facing::ALL as $face){
            [$dx, $dy, $dz] = Facing::offset($face);
            [$nx, $ny, $nz] = [$x + $dx, $y + $dy, $z + $dz];

            if($ny < $world->getMinY() || $ny > $world->getMaxY()){
                continue;
            }

            $chunk = $world->getChunk($nx >> 4, $nz >> 4);

            if($chunk === null){
                $missing = true;
                continue;
            }

            $neighbor = $chunk->getBlock($nx & 15, $ny, $nz & 15);

            if(LiquidEngine::isWater($neighbor) || in_array($neighbor->getName(), [BlockIds::KELP, BlockIds::SEAGRASS, BlockIds::BUBBLE_COLUMN], true) ||
                LiquidEngine::isWater($chunk->getBlock($nx & 15, $ny, $nz & 15, 1))){
                return;
            }
        }

        if($missing){
            $world->getBlockTicker()->schedule($x, $y, $z, self::CHUNK_WAIT);
        }else{
            $world->setBlock($x, $y, $z, self::dead($block));
        }
    }
}
