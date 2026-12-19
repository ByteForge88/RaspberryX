<?php

declare(strict_types=1);

namespace raspberry\block;

use raspberry\Server;

use raspberry\entity\projectile\Projectile;

use raspberry\math\Facing;
use raspberry\math\Vector3;

use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use raspberry\world\World;

use function max;
use function min;
use function str_ends_with;

class BlockControls{

    private const int STONE_BUTTON_TICKS = 20;
    private const int WOODEN_BUTTON_TICKS = 30;

    private function __construct(){
    }

    public static function activate(World $world, int $x, int $y, int $z, BlockState $block, ?int $facing = null) : bool{
        $name = $block->getName();

        if($block->hasProperty(BlockProperties::DOOR_HINGE_BIT)){
            if($name === BlockIds::IRON_DOOR){
                return false;
            }

            $lowerY = $block->getProperty(BlockProperties::UPPER_BLOCK_BIT) === true ? $y - 1 : $y;
            $lower = $world->getBlock($x, $lowerY, $z);
            $open = ($lower->getName() === $name ? $lower : $block)->getProperty(BlockProperties::OPEN_BIT) !== true;

            foreach([$lowerY, $lowerY + 1] as $doorY){
                $half = $world->getBlock($x, $doorY, $z);

                if($half->getName() === $name){
                    $world->setBlock($x, $doorY, $z, $half->withProperty(BlockProperties::OPEN_BIT, $open));
                }
            }

            self::play($world, $open ? LevelSoundEvent::DOOR_OPEN : LevelSoundEvent::DOOR_CLOSE, $x, $lowerY, $z, $world->getBlock($x, $lowerY, $z));
            return true;
        }

        if(str_ends_with($name, "trapdoor") && $block->hasProperty(BlockProperties::OPEN_BIT)){
            if($name === BlockIds::IRON_TRAPDOOR){
                return false;
            }

            $open = $block->getProperty(BlockProperties::OPEN_BIT) !== true;
            $block = $block->withProperty(BlockProperties::OPEN_BIT, $open);
            $world->setBlock($x, $y, $z, $block);
            self::play($world, $open ? LevelSoundEvent::TRAPDOOR_OPEN : LevelSoundEvent::TRAPDOOR_CLOSE, $x, $y, $z, $block);
            return true;
        }

        if(str_ends_with($name, "fence_gate")){
            $open = $block->getProperty(BlockProperties::OPEN_BIT) !== true;
            $block = $block->withProperty(BlockProperties::OPEN_BIT, $open);

            if($facing !== null && $open && $block->getProperty(BlockProperties::MINECRAFT_CARDINAL_DIRECTION) === Facing::name(Facing::opposite($facing))){
                $block = $block->withProperty(BlockProperties::MINECRAFT_CARDINAL_DIRECTION, Facing::name($facing));
            }

            $world->setBlock($x, $y, $z, $block);
            self::play($world, $open ? LevelSoundEvent::FENCE_GATE_OPEN : LevelSoundEvent::FENCE_GATE_CLOSE, $x, $y, $z, $block);
            return true;
        }

        if($name === BlockIds::LEVER){
            $open = $block->getProperty(BlockProperties::OPEN_BIT) !== true;
            $world->setBlock($x, $y, $z, $block->withProperty(BlockProperties::OPEN_BIT, $open));
            self::play($world, $open ? LevelSoundEvent::POWER_ON : LevelSoundEvent::POWER_OFF, $x, $y, $z);
            return true;
        }

        if(!$block->hasProperty(BlockProperties::BUTTON_PRESSED_BIT)){
            return false;
        }

        if($block->getProperty(BlockProperties::BUTTON_PRESSED_BIT) !== true){
            $world->setBlock($x, $y, $z, $block->withProperty(BlockProperties::BUTTON_PRESSED_BIT, true));
            self::play($world, LevelSoundEvent::BUTTON_CLICK_ON, $x, $y, $z, $block);

            self::scheduleButtonRelease($world, $x, $y, $z, $name);
        }

        return true;
    }

    public static function pressProjectileButton(World $world, int $x, int $y, int $z, BlockState $block) : void{
        if(!self::isStoneButton($block->getName())){
            self::activate($world, $x, $y, $z, $block);
        }
    }

    public static function getButtonImpact(BlockState $block, int $x, int $y, int $z, Vector3 $from, Vector3 $to) : ?Vector3{
        if(!$block->hasProperty(BlockProperties::BUTTON_PRESSED_BIT)){
            return null;
        }

        $depth = $block->getProperty(BlockProperties::BUTTON_PRESSED_BIT) === true ? 1 / 16 : 2 / 16;
        [$left, $bottom, $front, $right, $top, $back] = match($block->getProperty(BlockProperties::FACING_DIRECTION)){
            Facing::DOWN => [5 / 16, 1 - $depth, 6 / 16, 11 / 16, 1.0, 10 / 16],
            Facing::UP => [5 / 16, 0.0, 6 / 16, 11 / 16, $depth, 10 / 16],
            Facing::NORTH => [5 / 16, 6 / 16, 1 - $depth, 11 / 16, 10 / 16, 1.0],
            Facing::SOUTH => [5 / 16, 6 / 16, 0.0, 11 / 16, 10 / 16, $depth],
            Facing::WEST => [1 - $depth, 6 / 16, 5 / 16, 1.0, 10 / 16, 11 / 16],
            Facing::EAST => [0.0, 6 / 16, 5 / 16, $depth, 10 / 16, 11 / 16],
            default => [0.0, 0.0, 0.0, 0.0, 0.0, 0.0]
        };

        $dx = $to->x - $from->x;
        $dy = $to->y - $from->y;
        $dz = $to->z - $from->z;
        $enter = 0.0;
        $leave = 1.0;

        foreach([
            [$from->x - $x, $dx, $left, $right],
            [$from->y - $y, $dy, $bottom, $top],
            [$from->z - $z, $dz, $front, $back]
        ] as [$start, $delta, $min, $max]){
            if($delta === 0.0){
                if($start < $min || $start >= $max){
                    return null;
                }

                continue;
            }

            $a = ($min - $start) / $delta;
            $b = ($max - $start) / $delta;
            $enter = max($enter, min($a, $b));
            $leave = min($leave, max($a, $b));

            if($enter > $leave){
                return null;
            }
        }

        return $from->add($dx * $enter, $dy * $enter, $dz * $enter);
    }

    private static function isStoneButton(string $name) : bool{
        return $name === BlockIds::STONE_BUTTON || $name === BlockIds::POLISHED_BLACKSTONE_BUTTON;
    }

    private static function scheduleButtonRelease(World $world, int $x, int $y, int $z, string $name) : void{
        $stone = self::isStoneButton($name);
        $world->scheduleUpdate($stone ? self::STONE_BUTTON_TICKS : self::WOODEN_BUTTON_TICKS, static function() use ($world, $x, $y, $z, $name, $stone) : void{
            $current = $world->getBlock($x, $y, $z);

            if($current->getName() !== $name || $current->getProperty(BlockProperties::BUTTON_PRESSED_BIT) !== true){
                return;
            }

            if(!$stone){
                foreach($world->getEntities() as $entity){
                    if($entity instanceof Projectile && !$entity->isClosed() && $entity->getEmbeddedBlock() === [$x, $y, $z]){
                        self::scheduleButtonRelease($world, $x, $y, $z, $name);
                        return;
                    }
                }
            }

            $current = $current->withProperty(BlockProperties::BUTTON_PRESSED_BIT, false);
            $world->setBlock($x, $y, $z, $current);
            self::play($world, LevelSoundEvent::BUTTON_CLICK_OFF, $x, $y, $z, $current);
        });
    }

    private static function play(World $world, string $sound, int $x, int $y, int $z, ?BlockState $block = null) : void{
        $data = $block === null ? -1 : Server::getInstance()->getBlockTranslator()->getNetworkId($block);
        $world->broadcastPacket($x, $z, LevelSoundEventPacket::create($sound, $x + 0.5, $y + 0.5, $z + 0.5, $data));
    }
}