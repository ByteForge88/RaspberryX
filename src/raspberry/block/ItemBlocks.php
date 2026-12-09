<?php

declare(strict_types=1);

namespace raspberry\block;

use JsonException;
use RuntimeException;
use UnexpectedValueException;

use function dirname;
use function file_get_contents;
use function in_array;
use function is_array;
use function json_decode;
use function preg_replace;

use const JSON_THROW_ON_ERROR;

class ItemBlocks{

    /** @var array<string, array{block: string, wall?: string}>|null */
    private static ?array $items = null;

    /** @var list<string> */
    private static array $notPlaceable = [];

    private function __construct(){
    }

    /**
     * @return array{string, ?string}|null
     * @throws JsonException
     */
    public static function get(string $itemId, BlockStateRegistry $registry) : ?array{
        self::$items ??= self::load(dirname(__DIR__, 3) . "/resources/vanilla/item_blocks.json");

        if(isset(self::$items[$itemId])){
            return [self::$items[$itemId]["block"], self::$items[$itemId]["wall"] ?? null];
        }

        if(in_array($itemId, self::$notPlaceable, true) || !$registry->isRegistered($itemId)){
            return null;
        }

        return [$itemId, null];
    }

    public static function getItemIdForBlock(string $blockName) : ?string{
        $name = match($blockName){
            BlockIds::AIR, BlockIds::WATER, BlockIds::FLOWING_WATER, BlockIds::LAVA, BlockIds::FLOWING_LAVA,
            BlockIds::FIRE, BlockIds::SOUL_FIRE, BlockIds::PORTAL, BlockIds::END_PORTAL, "minecraft:end_gateway",
            BlockIds::PISTON_ARM_COLLISION, BlockIds::STICKY_PISTON_ARM_COLLISION => null,
            BlockIds::POWERED_COMPARATOR => BlockIds::UNPOWERED_COMPARATOR,
            BlockIds::POWERED_REPEATER => BlockIds::UNPOWERED_REPEATER,
            BlockIds::UNLIT_REDSTONE_TORCH => BlockIds::REDSTONE_TORCH,
            default => preg_replace('/^minecraft:lit_/', "minecraft:", $blockName)
        };

        if($name === null){
            return null;
        }

        self::$items ??= self::load(dirname(__DIR__, 3) . "/resources/vanilla/item_blocks.json");

        foreach(self::$items as $item => $placement){
            if($placement["block"] === $name || ($placement["wall"] ?? null) === $name){
                return $item;
            }
        }

        return $name;
    }

    /**
     * @return array<string, array{block: string, wall?: string}>
     * @throws JsonException
     */
    private static function load(string $path) : array{
        $contents = @file_get_contents($path);

        if($contents === false){
            throw new RuntimeException("Cannot read item blocks: {$path}");
        }

        $data = json_decode($contents, true, 8, JSON_THROW_ON_ERROR);

        if(!is_array($data) || !is_array($data["items"] ?? null) || !is_array($data["not_placeable"] ?? null)){
            throw new UnexpectedValueException("Item blocks have an invalid layout: {$path}");
        }

        self::$notPlaceable = $data["not_placeable"];

        return $data["items"];
    }
}