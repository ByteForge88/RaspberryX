<?php

declare(strict_types=1);

namespace raspberry\item;

use function array_keys;
use function in_array;
use function preg_match;
use function str_ends_with;
use function substr;

class ItemProperties{

    /** @var array<string, int> tool and weapon durability per material */
    private const array TIER_DURABILITY = [
        "wooden" => 59,
        "stone" => 131,
        "copper" => 190,
        "iron" => 250,
        "golden" => 32,
        "diamond" => 1561,
        "netherite" => 2031
    ];

    /** @var array<string, array{int, int, int, int}> armor durability per material: helmet, chestplate, leggings, boots */
    private const array ARMOR_DURABILITY = [
        "leather" => [55, 80, 75, 65],
        "chainmail" => [165, 240, 225, 195],
        "copper" => [121, 176, 165, 143],
        "iron" => [165, 240, 225, 195],
        "golden" => [77, 112, 105, 91],
        "diamond" => [363, 528, 495, 429],
        "netherite" => [407, 592, 555, 481]
    ];

    /** @var array<string, int> */
    private const array DURABILITY = [
        ItemIds::BOW => 384,
        ItemIds::CROSSBOW => 464,
        ItemIds::TRIDENT => 250,
        ItemIds::MACE => 500,
        ItemIds::SHIELD => 336,
        ItemIds::ELYTRA => 432,
        ItemIds::TURTLE_HELMET => 275,
        ItemIds::WOLF_ARMOR => 64,
        ItemIds::FISHING_ROD => 384,
        ItemIds::SHEARS => 238,
        ItemIds::FLINT_AND_STEEL => 64,
        ItemIds::CARROT_ON_A_STICK => 26,
        ItemIds::WARPED_FUNGUS_ON_A_STICK => 100,
        ItemIds::WOODEN_SPEAR => 60,
        ItemIds::GOLDEN_SPEAR => 30,
        ItemIds::STONE_SPEAR => 130,
        ItemIds::DIAMOND_SPEAR => 1560,
        ItemIds::NETHERITE_SPEAR => 2030,
        ItemIds::BRUSH => 64
    ];

    /** @var array<string, true> items that do not stack, besides everything with durability */
    private const array UNSTACKABLE = [
        ItemIds::SADDLE => true,
        ItemIds::CAKE => true,
        ItemIds::BED => true,
        ItemIds::POTION => true,
        ItemIds::SPLASH_POTION => true,
        ItemIds::LINGERING_POTION => true,
        ItemIds::MUSHROOM_STEW => true,
        ItemIds::RABBIT_STEW => true,
        ItemIds::BEETROOT_SOUP => true,
        ItemIds::SUSPICIOUS_STEW => true,
        ItemIds::TOTEM_OF_UNDYING => true,
        ItemIds::ENCHANTED_BOOK => true,
        ItemIds::WRITABLE_BOOK => true,
        ItemIds::GOAT_HORN => true,
        ItemIds::SPYGLASS => true,
        ItemIds::BUNDLE => true,
        ItemIds::MINECART => true,
        ItemIds::CHEST_MINECART => true,
        ItemIds::HOPPER_MINECART => true,
        ItemIds::TNT_MINECART => true,
        ItemIds::COMMAND_BLOCK_MINECART => true,
        ItemIds::LAVA_BUCKET => true,
        ItemIds::WATER_BUCKET => true,
        ItemIds::MILK_BUCKET => true,
        ItemIds::POWDER_SNOW_BUCKET => true
    ];

    /** @var array<string, true> items that stack to 16 */
    private const array STACK_16 = [
        ItemIds::ENDER_PEARL => true,
        ItemIds::SNOWBALL => true,
        ItemIds::EGG => true,
        ItemIds::BLUE_EGG => true,
        ItemIds::BROWN_EGG => true,
        ItemIds::BUCKET => true,
        ItemIds::BANNER => true,
        ItemIds::WRITTEN_BOOK => true,
        ItemIds::HONEY_BOTTLE => true,
        ItemIds::ARMOR_STAND => true,
        ItemIds::BLACK_CUSHION => true,
        ItemIds::RED_CUSHION => true,
        ItemIds::GREEN_CUSHION => true,
        ItemIds::BROWN_CUSHION => true,
        ItemIds::BLUE_CUSHION => true,
        ItemIds::PURPLE_CUSHION => true,
        ItemIds::CYAN_CUSHION => true,
        ItemIds::LIGHT_GRAY_CUSHION => true,
        ItemIds::GRAY_CUSHION => true,
        ItemIds::PINK_CUSHION => true,
        ItemIds::LIME_CUSHION => true,
        ItemIds::YELLOW_CUSHION => true,
        ItemIds::LIGHT_BLUE_CUSHION => true,
        ItemIds::MAGENTA_CUSHION => true,
        ItemIds::ORANGE_CUSHION => true,
        ItemIds::WHITE_CUSHION => true
    ];

    /** @var array<string, array{name: string, stackSize: int, durability: int, attackDamage: ?int}> */
    private static array $custom = [];

    private function __construct(){
    }

    public static function isLavaResistant(string $id) : bool{
        return match($id){
            ItemIds::ANCIENT_DEBRIS, ItemIds::NETHERITE_BLOCK, ItemIds::NETHERITE_INGOT, ItemIds::NETHERITE_SCRAP,
            ItemIds::NETHERITE_SWORD, ItemIds::NETHERITE_PICKAXE, ItemIds::NETHERITE_AXE, ItemIds::NETHERITE_SHOVEL,
            ItemIds::NETHERITE_HOE, ItemIds::NETHERITE_SPEAR, ItemIds::NETHERITE_HELMET, ItemIds::NETHERITE_CHESTPLATE,
            ItemIds::NETHERITE_LEGGINGS, ItemIds::NETHERITE_BOOTS, ItemIds::NETHERITE_HORSE_ARMOR, ItemIds::NETHERITE_NAUTILUS_ARMOR => true,
            default => false
        };
    }

    /**
     * @internal
     */
    public static function register(string $id, string $name, int $stackSize, int $durability = 0, ?int $attackDamage = null) : void{
        self::$custom[$id] = ["name" => $name, "stackSize" => $stackSize, "durability" => $durability, "attackDamage" => $attackDamage];
    }

    /** @return list<string> */
    public static function getCustomIds() : array{
        return array_keys(self::$custom);
    }

    public static function getCustomName(string $id) : ?string{
        return self::$custom[$id]["name"] ?? null;
    }

    public static function getCustomAttackDamage(string $id) : ?int{
        return self::$custom[$id]["attackDamage"] ?? null;
    }

    public static function getMaxStackSize(string $name) : int{
        if(isset(self::$custom[$name])){
            return self::$custom[$name]["stackSize"];
        }

        if(self::getMaxDurability($name) > 0 || isset(self::UNSTACKABLE[$name]) || self::isUnstackableFamily($name)){
            return 1;
        }

        if(isset(self::STACK_16[$name]) || str_ends_with($name, "_sign")){
            return 16;
        }

        return 64;
    }

    public static function getMaxDurability(string $name) : int{
        if(isset(self::$custom[$name])){
            return self::$custom[$name]["durability"];
        }

        if(isset(self::DURABILITY[$name])){
            return self::DURABILITY[$name];
        }

        if(preg_match('/^minecraft:([a-z]+)_(sword|shovel|pickaxe|axe|hoe|spear)$/D', $name, $matches) === 1){
            return self::TIER_DURABILITY[$matches[1]] ?? 0;
        }

        if(preg_match('/^minecraft:([a-z]+)_(helmet|chestplate|leggings|boots)$/D', $name, $matches) === 1){
            $durability = self::ARMOR_DURABILITY[$matches[1]] ?? null;

            if($durability !== null){
                return $durability[match($matches[2]){
                    "helmet" => 0,
                    "chestplate" => 1,
                    "leggings" => 2,
                    default => 3
                }];
            }
        }

        return 0;
    }

    /**
     * What kind of item the enchanting table and anvil see it as: "sword", "helmet", "bow",
     * "book"... null for items enchantments do not go on.
     */
    public static function getEnchantKind(string $name) : ?string{
        if(preg_match('/^minecraft:[a-z]+_(sword|shovel|pickaxe|axe|hoe|spear|helmet|chestplate|leggings|boots)$/D', $name, $matches) === 1){
            return self::getMaxDurability($name) > 0 ? $matches[1] : null;
        }

        return match($name){
            ItemIds::BOW, ItemIds::CROSSBOW, ItemIds::TRIDENT, ItemIds::FISHING_ROD, ItemIds::MACE, ItemIds::SHEARS, ItemIds::ELYTRA => substr($name, 10),
            ItemIds::BOOK => "book",
            ItemIds::CARVED_PUMPKIN, ItemIds::SKELETON_SKULL, ItemIds::WITHER_SKELETON_SKULL, ItemIds::ZOMBIE_HEAD, ItemIds::PLAYER_HEAD,
            ItemIds::CREEPER_HEAD, ItemIds::DRAGON_HEAD, ItemIds::PIGLIN_HEAD => "head",
            default => null
        };
    }

    /**
     * How well the enchanting table enchants it, 0 when it cannot.
     */
    public static function getMerchantability(string $name) : int{
        if(preg_match('/^minecraft:([a-z]+)_(sword|shovel|pickaxe|axe|hoe|spear|helmet|chestplate|leggings|boots)$/D', $name, $matches) === 1){
            $armor = in_array($matches[2], ["helmet", "chestplate", "leggings", "boots"], true);

            return match($matches[1]){
                "wooden", "leather", "netherite" => 15,
                "stone" => 5,
                "copper" => $armor ? 8 : 13,
                "iron", "turtle" => $armor ? 9 : 14,
                "chainmail" => 12,
                "golden" => $armor ? 25 : 22,
                "diamond" => 10,
                default => 0
            };
        }

        return match($name){
            ItemIds::MACE => 15,
            ItemIds::BOW, ItemIds::CROSSBOW, ItemIds::TRIDENT, ItemIds::FISHING_ROD, ItemIds::BOOK => 1,
            default => 0
        };
    }

    /**
     * The item (or item tag, starting with "#") an anvil repairs it with, null when nothing does.
     */
    public static function getRepairMaterial(string $name) : ?string{
        if(preg_match('/^minecraft:([a-z]+)_(sword|shovel|pickaxe|axe|hoe|spear|helmet|chestplate|leggings|boots)$/D', $name, $matches) === 1){
            return match($matches[1]){
                "wooden" => "#minecraft:planks",
                "stone" => "#minecraft:stone_tool_materials",
                "copper" => ItemIds::COPPER_INGOT,
                "iron", "chainmail" => ItemIds::IRON_INGOT,
                "golden" => ItemIds::GOLD_INGOT,
                "diamond" => ItemIds::DIAMOND,
                "netherite" => ItemIds::NETHERITE_INGOT,
                "leather" => ItemIds::LEATHER,
                "turtle" => ItemIds::TURTLE_SCUTE,
                default => null
            };
        }

        return match($name){
            ItemIds::ELYTRA => ItemIds::PHANTOM_MEMBRANE,
            ItemIds::SHIELD => "#minecraft:planks",
            ItemIds::MACE => ItemIds::BREEZE_ROD,
            ItemIds::WOLF_ARMOR => ItemIds::ARMADILLO_SCUTE,
            default => null
        };
    }

    private static function isUnstackableFamily(string $name) : bool{
        return preg_match('/^minecraft:(\w+_(boat|chest_boat|shulker_box|bundle|harness|banner_pattern|horse_armor|nautilus_armor)|music_disc_\w+|(axolotl|cod|pufferfish|salmon|tadpole|tropical_fish|sulfur_cube)_bucket)$/D', $name) === 1;
    }
}