<?php

declare(strict_types=1);

namespace raspberry\block;

use raspberry\item\Item;
use raspberry\item\ToolInfo;
use raspberry\item\enchantment\Enchantment;

use JsonException;
use RuntimeException;
use UnexpectedValueException;

use function array_map;
use function ceil;
use function decbin;
use function dirname;
use function file_get_contents;
use function is_array;
use function json_decode;
use function mt_getrandmax;
use function mt_rand;
use function substr_count;

use const JSON_THROW_ON_ERROR;
use const PHP_INT_MAX;

class BlockBreakInfo{

    public const array TIER_LEVELS = ["wooden" => 1, "stone" => 2, "iron" => 3, "diamond" => 4, "netherite" => 5];

    /** @var array<string, self>|null */
    private static ?array $blocks = null;

    /** -1: cannot be broken in survival, 0: breaks at once */
    private float $hardness;

    private ?string $tool;

    private ?string $tier;

    /** @var list<array{item: string, min: int, max: int, chance?: float, states?: array<string, string|int|bool>, binomial?: float, fortune_rolls?: int, fortune_bonus?: bool}> */
    private array $drops;

    /** @var list<Item>|null */
    private ?array $customDrops;

    private ?int $customXp;

    /**
     * @param list<array{item: string, min: int, max: int, chance?: float, states?: array<string, string|int|bool>, binomial?: float, fortune_rolls?: int, fortune_bonus?: bool}> $drops
     * @param list<Item>|null $customDrops
     */
    public function __construct(float $hardness, ?string $tool, ?string $tier, array $drops, ?array $customDrops = null, ?int $customXp = null){
        $this->hardness = $hardness;
        $this->tool = $tool;
        $this->tier = $tier;
        $this->drops = $drops;
        $this->customDrops = $customDrops;
        $this->customXp = $customXp;
    }

    /**
     * @throws JsonException
     */
    public static function get(string $name) : self{
        self::$blocks ??= self::load(dirname(__DIR__, 3) . "/resources/vanilla/block_breaking.json");
        return self::$blocks[$name] ?? new self(0.0, null, null, []);
    }

    /**
     * @internal
     */
    public static function register(string $name, self $info) : void{
        self::$blocks ??= self::load(dirname(__DIR__, 3) . "/resources/vanilla/block_breaking.json");
        self::$blocks[$name] = $info;
    }

    public function getHardness() : float{
        return $this->hardness;
    }

    public function isBreakable() : bool{
        return $this->hardness >= 0;
    }

    public function breaksInstantly() : bool{
        return $this->hardness == 0;
    }

    public function getTool() : ?string{
        return $this->tool;
    }

    public function getTier() : ?string{
        return $this->tier;
    }

    /**
     * Whether a player holding $item gets the drops.
     */
    public function canHarvest(Item $item) : bool{
        if($this->tier === null){
            return true;
        }

        return ToolInfo::getType($item->getId()) === $this->tool && ToolInfo::getTierLevel($item->getId()) >= self::TIER_LEVELS[$this->tier];
    }

    public function getBreakTicks(Item $item, string $blockName, float $speedMultiplier = 1.0) : int{
        if($this->hardness < 0){
            return PHP_INT_MAX;
        }

        if($this->hardness == 0){
            return 0;
        }

        $speed = ToolInfo::getSpeed($item->getId(), $this->tool, $blockName);

        if($speed > 1){
            $efficiency = $item->getEnchantmentLevel(Enchantment::EFFICIENCY);

            if($efficiency > 0){
                $speed += $efficiency * $efficiency + 1;
            }
        }

        $damagePerTick = $speed * $speedMultiplier / $this->hardness / ($this->canHarvest($item) ? 30 : 100);

        return $damagePerTick >= 1 ? 0 : (int) ceil(1 / $damagePerTick);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getDropEntries() : array{
        return $this->drops;
    }

    /**
     * @return list<Item>|null
     */
    public function getCustomDrops() : ?array{
        return $this->customDrops === null ? null : array_map(static fn(Item $item) : Item => clone $item, $this->customDrops);
    }

    public function getCustomXp() : ?int{
        return $this->customXp;
    }

    /**
     * What breaking $block with $item drops, nothing when the tool cannot harvest it. An
     * explosion breaks blocks with $anyTool: stone still drops cobblestone.
     *
     * @return list<Item>
     */
    public function getDrops(BlockState $block, Item $item, bool $anyTool = false) : array{
        if(!$anyTool && !$this->canHarvest($item)){
            return [];
        }

        $customDrops = $this->getCustomDrops();

        if($customDrops !== null){
            return $customDrops;
        }

        $name = $block->getName();

        if($name === BlockIds::PALE_MOSS_CARPET && $block->getProperty(BlockProperties::UPPER_BLOCK_BIT) === true){
            return [];
        }

        $count = match($name){
            BlockIds::SEA_PICKLE => $block->getProperty(BlockProperties::CLUSTER_COUNT) + 1,
            BlockIds::PINK_PETALS, BlockIds::WILDFLOWERS, BlockIds::LEAF_LITTER => $block->getProperty(BlockProperties::GROWTH) + 1,
            BlockIds::RESIN_CLUMP => substr_count(decbin($block->getProperty(BlockProperties::MULTI_FACE_DIRECTION_BITS)), "1"),
            default => $block->hasProperty(BlockProperties::CANDLES) ? $block->getProperty(BlockProperties::CANDLES) + 1 : null
        };

        if($count !== null){
            return $count > 0 ? [new Item($name, $count)] : [];
        }

        $candle = Cakes::getCandleId($block->getName());

        if($candle !== null){
            return [new Item($candle)];
        }

        $items = [];

        foreach($this->drops as $entry){
            foreach($entry["states"] ?? [] as $property => $value){
                if(!$block->hasProperty($property) || $block->getProperty($property) !== $value){
                    continue 2;
                }
            }

            if(isset($entry["chance"]) && mt_rand() / mt_getrandmax() >= $entry["chance"]){
                continue;
            }

            if(isset($entry["binomial"])){
                $count = $entry["min"];
                $fortune = $item->getEnchantmentLevel(Enchantment::FORTUNE);
                $trials = $entry["max"] - $count + $fortune * ($entry["fortune_rolls"] ?? 1);

                for($i = 0; $i < $trials; ++$i){
                    if(mt_rand() / mt_getrandmax() < $entry["binomial"]){
                        ++$count;
                    }
                }

                if($fortune > 0 && ($entry["fortune_bonus"] ?? false)){
                    $count += mt_rand(0, $fortune);
                }
            }else{
                $count = mt_rand($entry["min"], $entry["max"]);
            }

            if($count > 0){
                $items[] = new Item($entry["item"], $count);
            }
        }

        return $items;
    }

    /**
     * @return array<string, self>
     * @throws JsonException
     */
    private static function load(string $path) : array{
        $contents = @file_get_contents($path);

        if($contents === false){
            throw new RuntimeException("Cannot read block breaking data: {$path}");
        }

        $data = json_decode($contents, true, 8, JSON_THROW_ON_ERROR);

        if(!is_array($data) || !is_array($data["blocks"] ?? null)){
            throw new UnexpectedValueException("Block breaking data has an invalid layout: {$path}");
        }

        $blocks = [];

        foreach($data["blocks"] as $name => $entry){
            $blocks[$name] = new self((float) $entry["hardness"], $entry["tool"], $entry["tier"], $entry["drops"]);
        }

        return $blocks;
    }
}