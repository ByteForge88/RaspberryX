<?php

declare(strict_types=1);

namespace raspberry\player;

use raspberry\block\BlockCollision;

use raspberry\entity\Living;
use raspberry\entity\damage\DamageSource;
use raspberry\entity\effect\Effect;
use raspberry\entity\projectile\ThrownTrident;

use raspberry\item\Item;
use raspberry\item\ToolInfo;

use raspberry\math\Vector3;

use raspberry\network\mcpe\protocol\AnimatePacket;
use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use raspberry\world\Chunk;
use raspberry\world\World;

use function abs;
use function ceil;
use function floor;
use function max;
use function str_ends_with;

class Riptide{

    /**
     * Bedrock expands the player's attack box by one block on every side during the spin.
     */
    private const float REACH_PADDING = 1.0;

    private function __construct(){
    }

    /**
     * Returns the number of targets damaged during this tick of the spin.
     */
    public static function strike(Player $player, Item $weapon, Vector3 $origin) : int{
        $world = $player->getWorld();
        $base = ToolInfo::getAttackDamage($weapon->getId());
        $strength = 1.3 ** $player->getEffects()->getLevel(Effect::STRENGTH);
        $weakness = 0.8 ** $player->getEffects()->getLevel(Effect::WEAKNESS);
        $base = max(0.0, ($base * $strength + ($strength - 1.0) / 0.3) * $weakness + ($weakness - 1.0) / 0.4);
        $half = $player->getWidth() / 2;
        $height = $player->getHeight();
        $critical = $player->isCriticalHit();
        $hits = 0;

        foreach(self::nearby($player, $origin) as $target){
            if($player->isDead() || $player->getWorld() !== $world){
                break;
            }

            $at = $target->getPosition();
            $width = $half + $target->getWidth() / 2;
            $dx = $at->x - $origin->x;
            $dz = $at->z - $origin->z;
            $dy = $at->y - $origin->y;

            if(abs($dx) >= $width + self::REACH_PADDING || abs($dz) >= $width + self::REACH_PADDING ||
                $dy >= $height + self::REACH_PADDING || $dy + $target->getHeight() <= -self::REACH_PADDING ||
                !self::clearPath($world, $origin->add(0.0, $height / 2, 0.0), $at->add(0.0, $target->getHeight() / 2, 0.0))){
                continue;
            }

            $direct = abs($dx) < $width && abs($dz) < $width && $dy < $height && $dy + $target->getHeight() > 0.0;
            $impaling = ThrownTrident::getImpalingDamage($weapon, $target);
            $damage = $base + Player::getEnchantmentDamage($weapon, $target) - $impaling + floor($impaling);

            if($critical && $direct){
                $damage *= Player::CRITICAL_MULTIPLIER;
            }

            if(!$target->damage(new DamageSource(DamageSource::CAUSE_ENTITY_ATTACK, $damage, $player))){
                continue;
            }

            ++$hits;

            if($target->wasLastHitFresh()){
                $target->knockBack($dx, $dz);
            }

            $world->broadcastPacket($at->getFloorX(), $at->getFloorZ(), LevelSoundEventPacket::create(LevelSoundEvent::ITEM_TRIDENT_HIT, $at->x, $at->y, $at->z));

            if($critical && $direct){
                $world->broadcastPacket($at->getFloorX(), $at->getFloorZ(), AnimatePacket::create(AnimatePacket::ACTION_CRITICAL_HIT, $target->getId(), data: 55.0));
            }
        }

        return $hits;
    }

    /**
     * @return iterable<Living>
     */
    private static function nearby(Player $player, Vector3 $origin) : iterable{
        $world = $player->getWorld();

        foreach($world->getMobsInNearbyChunks($origin, 4.0) as $mob){
            if($mob->isAlive() && !$mob->isClosed()){
                yield $mob;
            }
        }

        if($player->getServer()->isPvpEnabled()){
            foreach($world->getPlayers() as $other){
                if($other !== $player && $other->isSpawned() && $other->isAlive() && !$other->isClosed() && !$other->getGameMode()->isInvulnerable()){
                    yield $other;
                }
            }
        }
    }

    private static function clearPath(World $world, Vector3 $from, Vector3 $to) : bool{
        $travel = $to->add(-$from->x, -$from->y, -$from->z);
        $steps = (int) ceil($travel->length() / 0.2);

        for($step = 1; $step <= $steps; ++$step){
            $fraction = $step / $steps;
            $point = $from->add($fraction * $travel->x, $fraction * $travel->y, $fraction * $travel->z);
            [$x, $y, $z] = [$point->getFloorX(), $point->getFloorY(), $point->getFloorZ()];
            $chunk = $world->getChunk($x >> 4, $z >> 4);

            if($chunk === null){
                return false;
            }

            if($y < Chunk::MIN_Y || $y > Chunk::MAX_Y){
                continue;
            }

            $block = $chunk->getBlock($x & 15, $y, $z & 15);
            $boxes = BlockCollision::getBoxes($block);

            if($boxes === null){
                if(BlockCollision::isFullCube($block) || str_ends_with($block->getName(), "glass")){
                    return false;
                }

                continue;
            }

            $scale = BlockCollision::BOX_SCALE;
            [$px, $py, $pz] = [($point->x - $x) * $scale, ($point->y - $y) * $scale, ($point->z - $z) * $scale];

            foreach($boxes as [$ax, $ay, $az, $bx, $by, $bz]){
                if($px >= $ax && $px <= $bx && $py >= $ay && $py <= $by && $pz >= $az && $pz <= $bz){
                    return false;
                }
            }
        }

        return true;
    }
}
