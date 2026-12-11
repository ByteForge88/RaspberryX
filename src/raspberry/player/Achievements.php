<?php

declare(strict_types=1);

namespace raspberry\player;

use raspberry\item\ItemIds;

use function in_array;
use function str_ends_with;

class Achievements{

    public const string OPEN_INVENTORY = "openInventory";
    public const string MINE_WOOD = "mineWood";
    public const string BUILD_WORKBENCH = "buildWorkBench";
    public const string BUILD_PICKAXE = "buildPickaxe";
    public const string BUILD_FURNACE = "buildFurnace";
    public const string ACQUIRE_IRON = "acquireIron";
    public const string BUILD_HOE = "buildHoe";
    public const string MAKE_BREAD = "makeBread";
    public const string BAKE_CAKE = "bakeCake";
    public const string BUILD_BETTER_PICKAXE = "buildBetterPickaxe";
    public const string COOK_FISH = "cookFish";
    public const string ON_A_RAIL = "onARail";
    public const string BUILD_SWORD = "buildSword";
    public const string KILL_ENEMY = "killEnemy";
    public const string KILL_COW = "killCow";
    public const string FLY_PIG = "flyPig";
    public const string DIAMONDS = "diamonds";
    public const string SNIPE_SKELETON = "snipeSkeleton";
    public const string PORTAL = "portal";
    public const string RETURN_TO_SENDER = "ghast";
    public const string BLAZE_ROD = "blazeRod";
    public const string BREW_POTION = "potion";
    public const string THE_END = "theEnd";
    public const string THE_END_EXIT = "theEnd2";
    public const string ENCHANTING_TABLE = "enchantments";
    public const string OVERKILL = "overkill";
    public const string BOOKSHELF = "bookcase";
    public const string EXPLORE_BIOMES = "exploreAllBiomes";
    public const string SPAWN_WITHER = "spawnWither";
    public const string KILL_WITHER = "killWither";
    public const string FULL_BEACON = "fullBeacon";
    public const string BREED_COW = "breedCow";
    public const string DIAMONDS_TO_YOU = "diamondsToYou";
    public const string OVERPOWERED = "overpowered";

    /** @var array<string, array{string, ?string}> */
    private const array ACHIEVEMENTS = [
        self::OPEN_INVENTORY => ["Taking Inventory", null],
        self::MINE_WOOD => ["Getting Wood", self::OPEN_INVENTORY],
        self::BUILD_WORKBENCH => ["Benchmarking", self::MINE_WOOD],
        self::BUILD_PICKAXE => ["Time to Mine!", self::BUILD_WORKBENCH],
        self::BUILD_FURNACE => ["Hot Topic", self::BUILD_PICKAXE],
        self::ACQUIRE_IRON => ["Acquire Hardware", self::BUILD_FURNACE],
        self::BUILD_HOE => ["Time to Farm!", self::BUILD_WORKBENCH],
        self::MAKE_BREAD => ["Bake Bread", self::BUILD_HOE],
        self::BAKE_CAKE => ["The Lie", self::BUILD_HOE],
        self::BUILD_BETTER_PICKAXE => ["Getting an Upgrade", self::BUILD_PICKAXE],
        self::COOK_FISH => ["Delicious Fish", self::BUILD_FURNACE],
        self::ON_A_RAIL => ["On A Rail", self::ACQUIRE_IRON],
        self::BUILD_SWORD => ["Time to Strike!", self::BUILD_WORKBENCH],
        self::KILL_ENEMY => ["Monster Hunter", self::BUILD_SWORD],
        self::KILL_COW => ["Cow Tipper", self::BUILD_SWORD],
        self::FLY_PIG => ["When Pigs Fly", self::KILL_COW],
        self::DIAMONDS => ["DIAMONDS!", self::ACQUIRE_IRON],
        self::SNIPE_SKELETON => ["Sniper Duel", self::KILL_ENEMY],
        self::PORTAL => ["We Need to Go Deeper", self::DIAMONDS],
        self::RETURN_TO_SENDER => ["Return to Sender", self::PORTAL],
        self::BLAZE_ROD => ["Into Fire", self::PORTAL],
        self::BREW_POTION => ["Local Brewery", self::BLAZE_ROD],
        self::THE_END => ["The End?", self::BLAZE_ROD],
        self::THE_END_EXIT => ["The End.", self::THE_END],
        self::ENCHANTING_TABLE => ["Enchanter", self::DIAMONDS],
        self::OVERKILL => ["Overkill", self::ENCHANTING_TABLE],
        self::BOOKSHELF => ["Librarian", self::ENCHANTING_TABLE],
        self::EXPLORE_BIOMES => ["Adventuring Time", self::THE_END],
        self::SPAWN_WITHER => ["The Beginning?", self::THE_END_EXIT],
        self::KILL_WITHER => ["The Beginning.", self::SPAWN_WITHER],
        self::FULL_BEACON => ["Beaconator", self::KILL_WITHER],
        self::BREED_COW => ["Repopulation", self::KILL_COW],
        self::DIAMONDS_TO_YOU => ["Diamonds to you!", self::DIAMONDS],
        self::OVERPOWERED => ["Overpowered", self::BUILD_BETTER_PICKAXE]
    ];

    /** @var array<string, int> */
    private const array BEDROCK_IDS = [
        self::OPEN_INVENTORY => 40,
        self::MINE_WOOD => 118,
        self::BUILD_WORKBENCH => 119,
        self::BUILD_PICKAXE => 120,
        self::BUILD_FURNACE => 121,
        self::ACQUIRE_IRON => 122,
        self::BUILD_BETTER_PICKAXE => 123,
        self::ON_A_RAIL => 29,
        self::KILL_ENEMY => 124,
        self::FLY_PIG => 56,
        self::DIAMONDS => 125,
        self::SNIPE_SKELETON => 38,
        self::RETURN_TO_SENDER => 37,
        self::OVERKILL => 30,
        self::FULL_BEACON => 63,
        self::DIAMONDS_TO_YOU => 10
    ];

    private function __construct(){
    }

    /** @return array{string, ?string}|null */
    public static function get(string $id) : ?array{
        return self::ACHIEVEMENTS[$id] ?? null;
    }

    public static function getBedrockId(string $id) : ?int{
        return self::BEDROCK_IDS[$id] ?? null;
    }

    /**
     * @internal
     *
     * @return list<string>
     */
    public static function forCraftedItem(string $item) : array{
        return match(true){
            $item === ItemIds::CRAFTING_TABLE => [self::BUILD_WORKBENCH],
            $item === ItemIds::FURNACE => [self::BUILD_FURNACE],
            $item === ItemIds::BREAD => [self::MAKE_BREAD],
            $item === ItemIds::CAKE => [self::BAKE_CAKE],
            $item === ItemIds::ENCHANTING_TABLE => [self::ENCHANTING_TABLE],
            $item === ItemIds::BOOKSHELF => [self::BOOKSHELF],
            $item === ItemIds::WOODEN_PICKAXE => [self::BUILD_PICKAXE],
            str_ends_with($item, "_pickaxe") => [self::BUILD_PICKAXE, self::BUILD_BETTER_PICKAXE],
            str_ends_with($item, "_hoe") => [self::BUILD_HOE],
            str_ends_with($item, "_sword") => [self::BUILD_SWORD],
            default => []
        };
    }

    /**
     * @internal
     */
    public static function onSmeltedItem(Player $player, string $item) : void{
        $id = match($item){
            ItemIds::IRON_INGOT => self::ACQUIRE_IRON,
            ItemIds::COOKED_COD, ItemIds::COOKED_SALMON => self::COOK_FISH,
            default => null
        };

        if($id !== null){
            $player->awardAchievement($id);
        }
    }

    /**
     * @internal
     */
    public static function onPickup(Player $player, string $item) : void{
        if($item === ItemIds::DIAMOND){
            $player->awardAchievement(self::DIAMONDS);
        }elseif($item === ItemIds::BLAZE_ROD){
            $player->awardAchievement(self::BLAZE_ROD);
        }elseif($item === ItemIds::LEATHER){
            $player->awardAchievement(self::KILL_COW);
        }elseif($player->hasAchievement(self::OPEN_INVENTORY) && !$player->hasAchievement(self::MINE_WOOD)){
            $logs = $player->getNetworkSession()->getServer()->getCraftingManager()->getItemTags()["minecraft:logs"] ?? [];

            if(in_array($item, $logs, true)){
                $player->awardAchievement(self::MINE_WOOD);
            }
        }
    }
}
