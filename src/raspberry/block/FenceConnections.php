<?php

declare(strict_types=1);

namespace raspberry\block;

use raspberry\block\growth\Nearby;

use raspberry\math\Facing;

use raspberry\world\Chunk;
use raspberry\world\World;

use raspberry\Server;

use function preg_match;
use function str_ends_with;

class FenceConnections{

    private const array SIDES = [
        Facing::DOWN => BlockProperties::MINECRAFT_CONNECTION_DOWN,
        Facing::UP => BlockProperties::MINECRAFT_CONNECTION_UP,
        Facing::NORTH => BlockProperties::MINECRAFT_CONNECTION_NORTH,
        Facing::SOUTH => BlockProperties::MINECRAFT_CONNECTION_SOUTH,
        Facing::WEST => BlockProperties::MINECRAFT_CONNECTION_WEST,
        Facing::EAST => BlockProperties::MINECRAFT_CONNECTION_EAST
    ];

    /** @var list<int>|null */
    private static ?array $states = null;

    /** @var array<string, bool> */
    private static array $anchors = [];

    private function __construct(){
    }

    private static function isFence(BlockState $block) : bool{
        return str_ends_with($block->getName(), "_fence") && $block->hasProperty(BlockProperties::MINECRAFT_CONNECTION_NORTH);
    }

    private static function hasConnections(BlockState $block) : bool{
        return self::isFence($block) || BlockCollision::isPane($block) || $block->getName() === BlockIds::CHORUS_PLANT;
    }

    public static function onBlockChanged(World $world, int $x, int $y, int $z, BlockState $old, BlockState $new) : void{
        if($old->getName() === $new->getName() && (!self::isGate($new) ||
            $old->getProperty(BlockProperties::MINECRAFT_CARDINAL_DIRECTION) === $new->getProperty(BlockProperties::MINECRAFT_CARDINAL_DIRECTION))){
            return;
        }

        if(self::hasConnections($new)){
            self::update($world, $x, $y, $z, $new);
        }

        foreach(Facing::ALL as $face){
            [$dx, $dy, $dz] = Facing::offset($face);
            $neighbor = Nearby::block($world, $x + $dx, $y + $dy, $z + $dz);

            if($neighbor !== null && $neighbor->hasProperty(self::SIDES[$face]) && self::hasConnections($neighbor)){
                self::update($world, $x + $dx, $y + $dy, $z + $dz, $neighbor);
            }
        }
    }

    /**
     * Repairs connections against neighbors in loaded chunks.
     */
    public static function onChunkLoaded(World $world, Chunk $chunk) : void{
        self::repair($world, $chunk);

        foreach(Facing::HORIZONTAL as $face){
            [$dx, , $dz] = Facing::offset($face);
            $neighbor = $world->getChunk($chunk->getX() + $dx, $chunk->getZ() + $dz);

            if($neighbor !== null){
                self::repair($world, $neighbor, Facing::opposite($face));
            }
        }
    }

    private static function repair(World $world, Chunk $chunk, ?int $edge = null) : void{
        if(self::$states === null){
            self::$states = [];
            $registry = Server::getInstance()->getBlockStateRegistry();

            foreach($registry->getBlockNames() as $name){
                $block = $registry->getDefaultState($name);

                if(self::hasConnections($block) || WallConnections::isWall($block) || WallConnections::isGate($block)){
                    foreach($registry->getAllStates($name) as $state){
                        self::$states[] = BlockStateIds::get($state);
                    }
                }
            }
        }

        foreach($chunk->findBlocks(self::$states) as [$x, $y, $z]){
            $onEdge = match($edge){
                Facing::NORTH => $z === 0,
                Facing::SOUTH => $z === 15,
                Facing::WEST => $x === 0,
                Facing::EAST => $x === 15,
                default => true
            };

            if($onEdge){
                $block = $chunk->getBlock($x, $y, $z);
                $worldX = ($chunk->getX() << 4) + $x;
                $worldZ = ($chunk->getZ() << 4) + $z;

                if(self::hasConnections($block)){
                    self::update($world, $worldX, $y, $worldZ, $block);
                }else{
                    WallConnections::updateAt($world, $worldX, $y, $worldZ);
                }
            }
        }
    }

    private static function update(World $world, int $x, int $y, int $z, BlockState $block) : void{
        $state = $block;

        foreach(self::SIDES as $face => $property){
            if(!$block->hasProperty($property)){
                continue;
            }

            [$dx, , $dz] = Facing::offset($face);
            $neighbor = Nearby::block($world, $x + $dx, $y, $z + $dz);

            if($neighbor !== null){
                $state = $state->withProperty($property, self::connectsTo($block, $neighbor, $face));
            }
        }

        if(!$state->equals($block)){
            $world->setBlock($x, $y, $z, $state);
        }
    }

    private static function isGate(BlockState $block) : bool{
        return str_ends_with($block->getName(), "fence_gate") && $block->hasProperty(BlockProperties::MINECRAFT_CARDINAL_DIRECTION);
    }

    private static function connectsTo(BlockState $block, BlockState $neighbor, int $face) : bool{
        $name = $neighbor->getName();

        if($block->getName() === BlockIds::CHORUS_PLANT){
            return $name === BlockIds::CHORUS_PLANT || $name === BlockIds::CHORUS_FLOWER || ($face === Facing::DOWN && $name === BlockIds::END_STONE);
        }

        if(BlockCollision::isPane($block)){
            return BlockCollision::isPane($neighbor) || WallConnections::isWall($neighbor) || self::isAnchor($neighbor);
        }

        if(self::isFence($neighbor)){
            return ($name === BlockIds::NETHER_BRICK_FENCE) === ($block->getName() === BlockIds::NETHER_BRICK_FENCE);
        }

        if(self::isGate($neighbor)){
            $gate = Facing::fromName($neighbor->getProperty(BlockProperties::MINECRAFT_CARDINAL_DIRECTION));
            return Facing::axis($gate) !== Facing::axis($face);
        }

        return self::isAnchor($neighbor);
    }

    private static function isAnchor(BlockState $block) : bool{
        $name = $block->getName();

        return self::$anchors[$name] ??= preg_match('/^minecraft:(pumpkin|carved_pumpkin|lit_pumpkin|melon_block|farmland|dirt_path|end_portal_frame)$/D', $name) !== 1 &&
            (BlockCollision::isFullCube($block) || preg_match('/^minecraft:(\w*glass|\w+_double_slab|ice|frosted_ice|honey_block|slime)$/D', $name) === 1);
    }
}