<?php

declare(strict_types=1);

namespace raspberry\block;

use raspberry\Server;

use raspberry\math\Facing;

use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use raspberry\world\World;

use function str_ends_with;

class BlockControls{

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

            $world->scheduleUpdate($name === BlockIds::STONE_BUTTON || $name === BlockIds::POLISHED_BLACKSTONE_BUTTON ? 20 : 30, static function() use ($world, $x, $y, $z, $name) : void{
                $current = $world->getBlock($x, $y, $z);

                if($current->getName() === $name && $current->getProperty(BlockProperties::BUTTON_PRESSED_BIT) === true){
                    $current = $current->withProperty(BlockProperties::BUTTON_PRESSED_BIT, false);
                    $world->setBlock($x, $y, $z, $current);
                    self::play($world, LevelSoundEvent::BUTTON_CLICK_OFF, $x, $y, $z, $current);
                }
            });
        }

        return true;
    }

    private static function play(World $world, string $sound, int $x, int $y, int $z, ?BlockState $block = null) : void{
        $data = $block === null ? -1 : Server::getInstance()->getBlockTranslator()->getNetworkId($block);
        $world->broadcastPacket($x, $z, LevelSoundEventPacket::create($sound, $x + 0.5, $y + 0.5, $z + 0.5, $data));
    }
}