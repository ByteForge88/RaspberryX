<?php

declare(strict_types=1);

namespace raspberry\block;

use raspberry\block\growth\Nearby;

use raspberry\math\Facing;

use raspberry\world\World;

use function preg_match;
use function str_ends_with;

class WallConnections{

    private const array SIDES = [
        Facing::NORTH => BlockProperties::WALL_CONNECTION_TYPE_NORTH,
        Facing::SOUTH => BlockProperties::WALL_CONNECTION_TYPE_SOUTH,
        Facing::WEST => BlockProperties::WALL_CONNECTION_TYPE_WEST,
        Facing::EAST => BlockProperties::WALL_CONNECTION_TYPE_EAST
    ];

    private function __construct(){
    }

    public static function onBlockChanged(World $world, int $x, int $y, int $z, BlockState $old, BlockState $new) : void{
        if(self::isWall($new) && $old->getName() === $new->getName()){
            return;
        }

        self::updateAt($world, $x, $y, $z);

        foreach(Facing::HORIZONTAL as $face){
            [$dx, , $dz] = Facing::offset($face);
            self::updateAt($world, $x + $dx, $y, $z + $dz);
        }

        self::updateAt($world, $x, $y - 1, $z);
    }

    public static function updateAt(World $world, int $x, int $y, int $z) : void{
        if($y < $world->getMinY() || $y > $world->getMaxY()){
            return;
        }

        $block = Nearby::block($world, $x, $y, $z);

        if($block === null){
            return;
        }

        if(self::isWall($block)){
            $state = self::wallState($world, $x, $y, $z, $block);
        }elseif(self::isGate($block)){
            $axis = Facing::axis(Facing::fromName($block->getProperty(BlockProperties::MINECRAFT_CARDINAL_DIRECTION)));
            $neighborX = $axis === "z" ? 1 : 0;
            $neighborZ = 1 - $neighborX;
            $left = Nearby::block($world, $x - $neighborX, $y, $z - $neighborZ);
            $right = Nearby::block($world, $x + $neighborX, $y, $z + $neighborZ);
            $inWall = self::isWall($left) || self::isWall($right) ||
                (($left === null || $right === null) && $block->getProperty(BlockProperties::IN_WALL_BIT));
            $state = $block->withProperty(BlockProperties::IN_WALL_BIT, $inWall);
        }else{
            return;
        }

        if(!$state->equals($block)){
            $world->setBlock($x, $y, $z, $state);
        }
    }

    private static function wallState(World $world, int $x, int $y, int $z, BlockState $wall) : BlockState{
        $above = Nearby::block($world, $x, $y + 1, $z);
        $tall = $above !== null && (self::isAnchor($above) || self::isGate($above) || $above->getName() === BlockIds::HOPPER ||
            ($above->hasProperty(BlockProperties::MINECRAFT_VERTICAL_HALF) && $above->getProperty(BlockProperties::MINECRAFT_VERTICAL_HALF) === "bottom"));
        $connections = [];

        foreach(self::SIDES as $face => $property){
            [$dx, , $dz] = Facing::offset($face);
            $neighbor = Nearby::block($world, $x + $dx, $y, $z + $dz);
            $connected = $neighbor === null ? $wall->getProperty($property) !== "none" : self::connectsTo($neighbor, $face);
            $connections[$face] = $connected;
            $wall = $wall->withProperty($property, $connected ? ($tall ? "tall" : "short") : "none");
        }

        $north = $connections[Facing::NORTH];
        $south = $connections[Facing::SOUTH];
        $west = $connections[Facing::WEST];
        $east = $connections[Facing::EAST];
        $straight = ($north && $south && !$west && !$east) || ($west && $east && !$north && !$south);
        $aboveNeedsPost = self::isWall($above) || ($above !== null && preg_match('/(?:_fence|(?:^|[:_])torch)$/D', $above->getName()) === 1);

        return $wall->withProperty(BlockProperties::WALL_POST_BIT, !$straight || $aboveNeedsPost);
    }

    public static function isWall(?BlockState $block) : bool{
        return $block !== null && $block->hasProperty(BlockProperties::WALL_POST_BIT);
    }

    public static function isGate(BlockState $block) : bool{
        return $block->hasProperty(BlockProperties::IN_WALL_BIT) && $block->hasProperty(BlockProperties::MINECRAFT_CARDINAL_DIRECTION);
    }

    private static function connectsTo(BlockState $block, int $face) : bool{
        if(self::isGate($block)){
            $axis = Facing::axis(Facing::fromName($block->getProperty(BlockProperties::MINECRAFT_CARDINAL_DIRECTION)));
            return $axis !== Facing::axis($face);
        }

        return self::isWall($block) || self::isAnchor($block) || preg_match('/(?:glass_pane|_bars)$/D', $block->getName()) === 1;
    }

    private static function isAnchor(BlockState $block) : bool{
        return preg_match('/^minecraft:(pumpkin|carved_pumpkin|lit_pumpkin|melon_block|farmland|dirt_path|end_portal_frame)$/D', $block->getName()) !== 1 &&
            (BlockCollision::isFullCube($block) || preg_match('/^minecraft:(\w*glass|ice|frosted_ice|honey_block|slime)$/D', $block->getName()) === 1);
    }
}