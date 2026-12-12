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

    public static function onBlockChanged(World $world, int $x, int $y, int $z, BlockState $old, BlockState $new) : void{
        if(self::isFence($new)){
            if($old->getName() === $new->getName()){
                return;
            }

            self::update($world, $x, $y, $z, $new);
        }elseif(!self::isFence($old) && !self::isGate($old) && !self::isGate($new) && self::isAnchor($old) === self::isAnchor($new)){
            return;
        }

        foreach(Nearby::HORIZONTAL as [$dx, , $dz]){
            $fence = Nearby::block($world, $x + $dx, $y, $z + $dz);

            if($fence !== null && self::isFence($fence)){
                self::update($world, $x + $dx, $y, $z + $dz, $fence);
            }
        }
    }

    /**
     * Repairs fences, walls and gates against neighbors in loaded chunks.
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

                if(self::isFence($block) || WallConnections::isWall($block) || WallConnections::isGate($block)){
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

                if(self::isFence($block)){
                    self::update($world, $worldX, $y, $worldZ, $block);
                }else{
                    WallConnections::updateAt($world, $worldX, $y, $worldZ);
                }
            }
        }
    }

    private static function update(World $world, int $x, int $y, int $z, BlockState $fence) : void{
        $state = $fence;

        foreach(self::SIDES as $face => $property){
            [$dx, , $dz] = Facing::offset($face);
            $neighbor = Nearby::block($world, $x + $dx, $y, $z + $dz);

            if($neighbor !== null){
                $state = $state->withProperty($property, self::connectsTo($fence, $neighbor, $face));
            }
        }

        if(!$state->equals($fence)){
            $world->setBlock($x, $y, $z, $state);
        }
    }

    private static function isGate(BlockState $block) : bool{
        return str_ends_with($block->getName(), "fence_gate") && $block->hasProperty(BlockProperties::MINECRAFT_CARDINAL_DIRECTION);
    }

    private static function connectsTo(BlockState $fence, BlockState $neighbor, int $face) : bool{
        $name = $neighbor->getName();

        if(self::isFence($neighbor)){
            return ($name === BlockIds::NETHER_BRICK_FENCE) === ($fence->getName() === BlockIds::NETHER_BRICK_FENCE);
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