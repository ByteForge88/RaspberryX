<?php

declare(strict_types=1);

namespace raspberry\block;

use raspberry\Server;

use raspberry\network\mcpe\protocol\LevelEventPacket;
use raspberry\network\mcpe\protocol\types\LevelEvent;

use raspberry\world\World;

use function abs;
use function max;
use function mt_rand;

class DragonEgg{

    private const int HORIZONTAL_RANGE = 15;
    private const int VERTICAL_RANGE = 7;
    private const int TELEPORT_ATTEMPTS = 1000;

    private function __construct(){
    }

    /**
     * Moves a dragon egg to nearby open air in a loaded chunk. Returns false if it cannot move.
     */
    public static function teleport(World $world, int $x, int $y, int $z) : bool{
        if($world->isClosed() || $y < $world->getMinY() || $y > $world->getMaxY() || !$world->isChunkLoaded($x >> 4, $z >> 4)){
            return false;
        }

        $egg = $world->getBlock($x, $y, $z);

        if($egg->getName() !== BlockIds::DRAGON_EGG){
            return false;
        }

        $maxY = $world->getMaxY();

        for($attempt = 0; $attempt < self::TELEPORT_ATTEMPTS; ++$attempt){
            $dx = mt_rand(0, self::HORIZONTAL_RANGE) - mt_rand(0, self::HORIZONTAL_RANGE);
            $dy = max(0, mt_rand(0, self::VERTICAL_RANGE) - mt_rand(0, self::VERTICAL_RANGE));
            $dz = mt_rand(0, self::HORIZONTAL_RANGE) - mt_rand(0, self::HORIZONTAL_RANGE);
            [$toX, $toY, $toZ] = [$x + $dx, $y + $dy, $z + $dz];

            if($toY > $maxY){
                continue;
            }

            $chunk = $world->getChunk($toX >> 4, $toZ >> 4);

            if($chunk === null || $chunk->getBlock($toX & 15, $toY, $toZ & 15)->getName() !== BlockIds::AIR ||
                $chunk->getBlock($toX & 15, $toY, $toZ & 15, 1)->getName() !== BlockIds::AIR){
                continue;
            }

            $air = Server::getInstance()->getBlockStateRegistry()->getDefaultState(BlockIds::AIR);
            $world->setBlock($x, $y, $z, $air);
            $world->setBlock($toX, $toY, $toZ, $egg);

            //The Bedrock trail encodes the distance back to the source, with separate sign bits.
            $data = (abs($dx) << 16) | (abs($dy) << 8) | abs($dz);
            $data |= ($dx > 0 ? 1 << 24 : 0) | ($dy > 0 ? 1 << 25 : 0) | ($dz > 0 ? 1 << 26 : 0);
            $world->broadcastPacket($x, $z, LevelEventPacket::create(LevelEvent::PARTICLES_DRAGON_EGG, $x, $y, $z, $data));
            return true;
        }

        return false;
    }
}