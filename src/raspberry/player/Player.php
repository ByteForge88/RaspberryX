<?php

declare(strict_types=1);

namespace raspberry\player;

use raspberry\entity\Entity;
use raspberry\entity\EntityProperties;
use raspberry\entity\Human;
use raspberry\entity\Living;
use raspberry\entity\Mob;
use raspberry\entity\Skin;
use raspberry\entity\Vehicle;
use raspberry\entity\Rideable;
use raspberry\entity\damage\DamageSource;
use raspberry\entity\object\ExperienceOrb;
use raspberry\entity\object\ItemEntity;
use raspberry\entity\object\LeashKnot;
use raspberry\entity\object\NPC;
use raspberry\entity\object\Minecart;
use raspberry\entity\object\Painting;
use raspberry\entity\effect\Effect;
use raspberry\entity\effect\EffectInstance;
use raspberry\entity\projectile\FishingHook;
use raspberry\entity\projectile\Fireball;
use raspberry\entity\projectile\WindCharge;
use raspberry\entity\projectile\ThrownTrident;

use raspberry\event\player\PlayerBedEnterEvent;
use raspberry\event\player\PlayerBedLeaveEvent;
use raspberry\event\player\PlayerClientOptionsChangeEvent;
use raspberry\event\player\PlayerCreditsFinishedEvent;
use raspberry\event\player\PlayerDeathEvent;
use raspberry\event\player\PlayerEmoteEvent;
use raspberry\event\player\PlayerExhaustEvent;
use raspberry\event\player\PlayerExperienceChangeEvent;
use raspberry\event\player\PlayerGameModeChangeEvent;
use raspberry\event\player\PlayerJumpEvent;
use raspberry\event\player\PlayerKickEvent;
use raspberry\event\player\PlayerTransferEvent;
use raspberry\event\player\PlayerMatchmakingCancelEvent;
use raspberry\event\player\PlayerPartyChangeEvent;
use raspberry\event\player\PlayerPartyDestinationResponseEvent;
use raspberry\event\player\PlayerOnlineMusicRequestEvent;
use raspberry\event\player\PlayerRespawnEvent;
use raspberry\event\player\PlayerToggleFlightEvent;
use raspberry\event\player\PlayerToggleGlideEvent;
use raspberry\event\player\PlayerToggleSneakEvent;
use raspberry\event\player\PlayerToggleSprintEvent;
use raspberry\event\player\PlayerToggleSwimEvent;

use raspberry\event\inventory\InventoryCursorDragEvent;

use raspberry\form\Form;
use raspberry\form\DataDrivenForm;
use raspberry\form\FormSession;

use raspberry\inventory\ArmorInventory;
use raspberry\inventory\FurnaceOptions;
use raspberry\inventory\Inventory;
use raspberry\inventory\MountInventory;
use raspberry\inventory\TradeOffer;
use raspberry\inventory\InventoryOptions;
use raspberry\inventory\PlayerInventory;

use raspberry\item\Item;
use raspberry\item\ItemIds;
use raspberry\item\ToolInfo;
use raspberry\item\ArmorInfo;
use raspberry\item\Durability;
use raspberry\item\ItemSerializer;
use raspberry\item\enchantment\Enchantment;

use raspberry\nbt\tag\CompoundTag;
use raspberry\nbt\tag\DoubleTag;
use raspberry\nbt\tag\FloatTag;
use raspberry\nbt\tag\ListTag;
use raspberry\nbt\tag\StringTag;
use raspberry\nbt\tag\Tag;
use raspberry\nbt\NbtException;

use raspberry\block\Beds;
use raspberry\block\BigDripleaf;
use raspberry\block\BlockIds;
use raspberry\block\BlockState;
use raspberry\block\BlockCollision;
use raspberry\block\BlockProperties;
use raspberry\block\PointedDripstone;
use raspberry\block\growth\Farmland;

use raspberry\command\CommandFeedback;
use raspberry\command\CommandSender;

use raspberry\lang\Translation;

use raspberry\math\Vector3;

use raspberry\network\mcpe\auth\AuthenticatedLogin;
use raspberry\network\mcpe\ContainerWindow;
use raspberry\network\mcpe\NetworkSession;
use raspberry\network\mcpe\TradeWindow;
use raspberry\network\mcpe\protocol\Packet;
use raspberry\network\mcpe\protocol\ActorEventPacket;
use raspberry\network\mcpe\protocol\AnimatePacket;
use raspberry\network\mcpe\protocol\AwardAchievementPacket;
use raspberry\network\mcpe\protocol\EmotePacket;
use raspberry\network\mcpe\protocol\EmoteListPacket;
use raspberry\network\mcpe\protocol\LevelEventPacket;
use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\PlayerArmorDamagePacket;
use raspberry\network\mcpe\protocol\MobEffectPacket;
use raspberry\network\mcpe\protocol\SetActorMotionPacket;
use raspberry\network\mcpe\protocol\ChangeMobPropertyPacket;
use raspberry\network\mcpe\protocol\PlayerUpdateEntityOverridesPacket;
use raspberry\network\mcpe\protocol\PlayerSkinPacket;
use raspberry\network\mcpe\protocol\ServerStatsPacket;
use raspberry\network\mcpe\protocol\SyncWorldClocksPacket;
use raspberry\network\mcpe\protocol\ClientboundAttributeLayerSyncPacket;
use raspberry\network\mcpe\protocol\TrimDataPacket;
use raspberry\network\mcpe\protocol\MovementEffectPacket;
use raspberry\network\mcpe\protocol\SetTitlePacket;
use raspberry\network\mcpe\protocol\TextPacket;
use raspberry\network\mcpe\protocol\ScriptMessagePacket;
use raspberry\network\mcpe\protocol\ToastRequestPacket;
use raspberry\network\mcpe\protocol\CameraInstructionPacket;
use raspberry\network\mcpe\protocol\CameraPresetsPacket;
use raspberry\network\mcpe\protocol\CameraAimAssistPacket;
use raspberry\network\mcpe\protocol\CameraAimAssistPresetsPacket;
use raspberry\network\mcpe\protocol\CameraAimAssistActorPriorityPacket;
use raspberry\network\mcpe\protocol\CameraSplinePacket;
use raspberry\network\mcpe\protocol\ClientCameraAimAssistPacket;
use raspberry\network\mcpe\protocol\CameraShakePacket;
use raspberry\network\mcpe\protocol\GraphicsOverrideParameterPacket;
use raspberry\network\mcpe\protocol\OnScreenTextureAnimationPacket;
use raspberry\network\mcpe\protocol\ClientboundTextureShiftPacket;
use raspberry\network\mcpe\protocol\ClientboundDebugRendererPacket;
use raspberry\network\mcpe\protocol\PrimitiveShapesPacket;
use raspberry\network\mcpe\protocol\ClientboundControlSchemeSetPacket;
use raspberry\network\mcpe\protocol\UpdateClientInputLocksPacket;
use raspberry\network\mcpe\protocol\PlayerFogPacket;
use raspberry\network\mcpe\protocol\PlaySoundPacket;
use raspberry\network\mcpe\protocol\SpawnExperienceOrbPacket;
use raspberry\network\mcpe\protocol\StructureTemplateDataResponsePacket;
use raspberry\network\mcpe\protocol\GameTestResultsPacket;
use raspberry\network\mcpe\protocol\types\StructureTemplateResponseType;
use raspberry\network\mcpe\protocol\ClientboundOnlineMusicPlaybackResponsePacket;
use raspberry\network\mcpe\protocol\ClientboundMusicPlaybackFailurePacket;
use raspberry\network\mcpe\protocol\ClientboundPlayAudioContentPacket;
use raspberry\network\mcpe\protocol\ClientboundUpdateSoundDataPacket;
use raspberry\network\mcpe\protocol\SetHudPacket;
use raspberry\network\mcpe\protocol\ShowCreditsPacket;
use raspberry\network\mcpe\protocol\ShowProfilePacket;
use raspberry\network\mcpe\protocol\ServerPresenceInfoPacket;
use raspberry\network\mcpe\protocol\ServerStoreInfoPacket;
use raspberry\network\mcpe\protocol\ShowStoreOfferPacket;
use raspberry\network\mcpe\protocol\types\StoreOfferRedirectType;
use raspberry\network\mcpe\protocol\SetCommandsEnabledPacket;
use raspberry\network\mcpe\protocol\types\BedrockPermissionLevel;
use raspberry\network\mcpe\protocol\ClientboundMatchmakingStatePacket;
use raspberry\network\mcpe\protocol\SendPartyDestinationCookiePacket;
use raspberry\network\mcpe\protocol\types\PartyDestinationCookieIntent;
use raspberry\network\mcpe\protocol\SetPlayerInventoryOptionsPacket;
use raspberry\network\mcpe\protocol\SetPlayerFurnaceOptionsPacket;
use raspberry\network\mcpe\protocol\StopSoundPacket;
use raspberry\network\mcpe\protocol\UpdateBlockPacket;
use raspberry\network\mcpe\protocol\types\AudioContentRegistration;
use raspberry\network\mcpe\protocol\types\CameraPreset;
use raspberry\network\mcpe\protocol\types\CameraAimAssist;
use raspberry\network\mcpe\protocol\types\CameraAimAssistActorPriority;
use raspberry\network\mcpe\protocol\types\CameraAimAssistCategory;
use raspberry\network\mcpe\protocol\types\CameraAimAssistPreset;
use raspberry\network\mcpe\protocol\types\CameraSpline;
use raspberry\network\mcpe\protocol\types\LevelEvent;
use raspberry\network\mcpe\protocol\types\GraphicsOverrideParameterType;
use raspberry\network\mcpe\protocol\types\TextureShiftAction;
use raspberry\network\mcpe\protocol\types\EntityPropertyOverrideAction;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;
use raspberry\network\mcpe\protocol\types\MovementEffectType;
use raspberry\network\mcpe\protocol\types\PrimitiveShape;
use raspberry\network\mcpe\protocol\types\PrimitiveShapeType;
use raspberry\network\mcpe\protocol\types\WorldClock;
use raspberry\network\mcpe\protocol\types\EnvironmentAttribute;
use raspberry\network\mcpe\protocol\types\EnvironmentAttributeLayer;
use raspberry\network\mcpe\protocol\types\EnvironmentAttributeLayerSettings;
use raspberry\network\mcpe\protocol\types\WorldClockMarker;
use raspberry\network\mcpe\protocol\types\WorldClockOperation;
use raspberry\network\mcpe\protocol\types\WorldClockState;
use raspberry\network\mcpe\resourcepack\ResourcePack;

use raspberry\permission\PermissionLevel;
use raspberry\permission\PermissibleTrait;
use raspberry\permission\PermissionManager;

use raspberry\utils\TextFormat;
use raspberry\utils\UUID;

use raspberry\world\Chunk;
use raspberry\world\Dimension;
use raspberry\world\Explosion;
use raspberry\world\GameRules;
use raspberry\world\World;
use raspberry\world\structure\StructureTemplate;

use raspberry\Server;
use raspberry\world\Difficulty;
use raspberry\world\WorldManager;

use Closure;
use InvalidArgumentException;
use JsonException;

use function abs;
use function array_any;
use function array_is_list;
use function array_keys;
use function array_map;
use function array_search;
use function array_values;
use function sin;
use function ceil;
use function cos;
use function count;
use function deg2rad;
use function floor;
use function in_array;
use function is_bool;
use function is_finite;
use function is_int;
use function is_string;
use function range;
use function intdiv;
use function max;
use function min;
use function mt_getrandmax;
use function mt_rand;
use function microtime;
use function preg_match;
use function sqrt;
use function strcmp;
use function strlen;
use function time;

class Player extends Human implements CommandSender{
    use PermissibleTrait;

    public const int MAX_XP_LEVEL = 24791;

    /** a head inside a full block takes this much damage every this many ticks */
    private const float SUFFOCATION_DAMAGE = 1.0;
    private const int SUFFOCATION_TICKS = 10;

    private const int FIRE_SECONDS = 8;
    private const int LAVA_SECONDS = 15;

    private const int TURTLE_BREATHING_TICKS = 200;

    private const int MAX_PENDING_ONLINE_MUSIC_REQUESTS = 32;
    private const int ONLINE_MUSIC_TIMEOUT_TICKS = 200;
    private const int MAX_REGISTERED_AUDIO_CONTENT = 64;

    /** falls up to this many blocks do no damage */
    public const float SAFE_FALL_DISTANCE = 3.0;
    public const float GLIDE_HEIGHT = 0.6;

    /** blocks that catch a falling player, by climbing them or getting stuck in them */
    private const array BREAKS_FALL = [
        BlockIds::LADDER => true,
        BlockIds::VINE => true,
        BlockIds::SCAFFOLDING => true,
        BlockIds::WEEPING_VINES => true,
        BlockIds::TWISTING_VINES => true,
        BlockIds::CAVE_VINES => true,
        BlockIds::CAVE_VINES_BODY_WITH_BERRIES => true,
        BlockIds::CAVE_VINES_HEAD_WITH_BERRIES => true,
        BlockIds::WEB => true,
        BlockIds::SWEET_BERRY_BUSH => true,
        BlockIds::POWDER_SNOW => true
    ];

    /** how far a hit reaches from the eyes to the target's box, with some room for lag */
    public const float ATTACK_REACH = 3.0;
    public const float CREATIVE_ATTACK_REACH = 5.0;
    private const float REACH_LEEWAY = 1.5;

    /** a hit while falling does half as much again */
    public const float CRITICAL_MULTIPLIER = 1.5;

    /** extra push from a sprinting hit, and from each level of knockback */
    public const float SPRINT_KNOCKBACK = 0.5;

    /** what sharpness adds per level on Bedrock; smite and bane of arthropods add 2.5 */
    public const float SHARPNESS_DAMAGE = 1.25;
    public const float SMITE_DAMAGE = 2.5;

    public const int ENDER_CHEST_SIZE = 27;

    /** the UI inventory holds the item on the cursor and what the creative menu or crafting makes */
    public const int UI_SIZE = 54;
    public const int UI_CURSOR = 0;
    public const int UI_CREATED_OUTPUT = 50;

    /** first slot of the 2x2 crafting grid of the inventory screen, and of the crafting table's 3x3 grid */
    public const int UI_CRAFTING_SMALL = 28;
    public const int UI_CRAFTING_LARGE = 32;

    /** the input slots of the work blocks */
    public const int UI_ANVIL_INPUT = 1;
    public const int UI_ANVIL_MATERIAL = 2;
    public const int UI_STONECUTTER_INPUT = 3;
    public const int UI_TRADE_INPUT_ONE = 4;
    public const int UI_TRADE_INPUT_TWO = 5;
    public const int UI_LEGACY_TRADE_INPUT_ONE = 6;
    public const int UI_LEGACY_TRADE_INPUT_TWO = 7;
    public const int UI_LOOM_INPUT = 9;
    public const int UI_LOOM_DYE = 10;
    public const int UI_LOOM_PATTERN = 11;
    public const int UI_CARTOGRAPHY_INPUT = 12;
    public const int UI_CARTOGRAPHY_ADDITIONAL = 13;
    public const int UI_ENCHANTING_INPUT = 14;
    public const int UI_ENCHANTING_LAPIS = 15;
    public const int UI_GRINDSTONE_INPUT = 16;
    public const int UI_GRINDSTONE_ADDITIONAL = 17;
    public const int UI_BEACON_PAYMENT = 27;
    public const int UI_SMITHING_INPUT = 51;
    public const int UI_SMITHING_MATERIAL = 52;
    public const int UI_SMITHING_TEMPLATE = 53;

    private NetworkSession $session;

    private Scoreboard $scoreboard;

    private BossBar $bossBar;

    private LocatorBar $locatorBar;

    private FormSession $forms;

    private ?InventoryOptions $inventoryOptions = null;

    /** @var array<int, FurnaceOptions> */
    private array $furnaceOptions = [];

    private ?int $inputLocks = null;

    private ?int $controlScheme = null;

    private bool $commandsEnabled = true;

    private bool $armorVisible = true;

    private bool $showNameTags = false;

    private bool $autoJump = true;

    private bool $showingCredits = false;

    private bool $movementDebugEnabled = false;

    private ?GraphicsMode $graphicsMode = null;

    private ?bool $filterProfanity = null;

    /**
     * @var array<string, CameraPreset>
     */
    private array $cameraPresets;

    /**
     * @var array<string, CameraAimAssistCategory>
     */
    private array $cameraAimAssistCategories = [];

    /**
     * @var array<string, CameraAimAssistPreset>
     */
    private array $cameraAimAssistPresets = [];

    /**
     * @var array<string, CameraSpline>
     */
    private array $cameraSplines = [];

    private string $activeCameraPreset = CameraPreset::FIRST_PERSON;

    private ?CameraAimAssist $cameraAimAssist = null;

    private bool $cameraAimAssistFromPreset = false;

    private AuthenticatedLogin $identity;

    private GameMode $gameMode;

    private bool $spawned = false;

    private bool $flying;
    private bool $gliding = false;
    private int $glideTicks = 0;

    private ?bool $allowFlight = null;

    private bool $dead = false;

    private bool $swimming = false;

    private bool $sprinting = false;

    private bool $sneaking = false;

    private bool $draggingCursorItem = false;

    private ?ClientboundMatchmakingStatePacket $matchmakingState = null;

    private ?PlayerPartyInfo $partyInfo = null;

    private ?SendPartyDestinationCookiePacket $pendingPartyDestination = null;

    private int $partyDestinationExpiresAt = 0;

    /** @var array<int, array{PlayerOnlineMusicRequestEvent, int}> */
    private array $pendingOnlineMusicRequests = [];

    /** @var array<string, array{OnlineMusicTrack, int}> */
    private array $registeredAudioContent = [];

    /** what the interact button says on touch screens, for the mob the player looks at */
    private string $interactText = "";

    /** blocks fallen since the player last stood on something */
    private float $fallDistance = 0.0;
    private ?float $windChargeFallOrigin = null;
    private int $windChargeTick = 0;
    private float $clientMotionX = 0.0;
    private float $clientMotionY = 0.0;
    private float $clientMotionZ = 0.0;

    /** whether the player walked since the surrounding blocks were last checked, sweet berry bushes only prick moving players */
    private bool $movedSinceContact = false;

    private bool $onGround = true;

    private int $lastSuffocationTick = 0;

    private int $xpLevel = 0;

    /** how far to the next level, 0 to 1 */
    private float $xpProgress = 0.0;

    /** picks the enchanting table's offers, changes after every enchant */
    private int $enchantmentSeed = 0;

    /** translation key of the death message for the next death, e.g. "death.attack.outOfWorld" */
    private ?string $deathCause = null;

    private ?Vector3 $lastDeathPosition = null;
    private ?string $lastDeathWorldName = null;
    private Dimension $lastDeathDimension = Dimension::OVERWORLD;

    /** personal spawn point (/spawnpoint), null to use the world spawn */
    private ?Vector3 $spawnPosition = null;

    private ?string $spawnWorldName = null;

    private Dimension $spawnDimension = Dimension::OVERWORLD;

    /** whether the spawn point is a bed, which has to still be there when the player respawns */
    private bool $spawnAtBed = false;

    /** the head of the bed the player is asleep in, null while they are up */
    private ?Vector3 $sleepingAt = null;

    /** how long the player has been asleep, the night goes by after Sleeping::SKIP_TICKS */
    private int $sleepTicks = 0;

    /** when the player first joined */
    private int $firstPlayed;

    /** when the player was last saved before this join */
    private int $lastPlayed;

    private PlayerInventory $inventory;

    private ArmorInventory $armorInventory;

    private Inventory $offHandInventory;

    private Inventory $enderInventory;

    private Inventory $uiInventory;

    private RecipeBook $recipeBook;

    /** @var array<string, true> */
    private array $achievements = [];

    /** @var list<UUID> */
    private array $equippedEmotes = [];

    private BlockBreaker $blockBreaker;

    private BlockPlacer $blockPlacer;

    private BookEditor $bookEditor;

    private ItemPicker $itemPicker;

    private ContainerOpener $containerOpener;

    private ItemUser $itemUser;

    private Shield $shield;

    private PortalTravel $portalTravel;

    public ?FishingHook $fishingHook = null{
        get{
            return $this->fishingHook !== null && !$this->fishingHook->isClosed() ? $this->fishingHook : null;
        }

        set{
            $this->fishingHook = $value;
        }
    }

    private ?Rideable $vehicle = null;

    private ?Vector3 $minecartStart = null;

    private ?MovementCheck $movementCheck = null;

    public function __construct(World $world, Vector3 $position, NetworkSession $session, AuthenticatedLogin $identity, GameMode $gameMode, Skin $skin){
        $this->session = $session;
        $this->scoreboard = new Scoreboard($session);
        $this->bossBar = new BossBar($this);
        $this->locatorBar = new LocatorBar($this);
        $this->forms = new FormSession($this);
        $this->cameraPresets = CameraPreset::defaults();
        $this->identity = $identity;
        $graphicsMode = $identity->clientData->GraphicsMode ?? null;
        $filterProfanity = $identity->clientData->FilterProfanity ?? null;
        $this->graphicsMode = is_int($graphicsMode) ? GraphicsMode::tryFrom($graphicsMode) : null;
        $this->filterProfanity = is_bool($filterProfanity) ? $filterProfanity : null;
        $this->gameMode = $gameMode;
        $this->flying = $gameMode->forcesFlying();
        $this->firstPlayed = (int) (microtime(true) * 1000);
        $this->lastPlayed = $this->firstPlayed;
        $this->inventory = new PlayerInventory;
        $this->armorInventory = new ArmorInventory;
        $this->offHandInventory = new Inventory(1);
        $this->enderInventory = new Inventory(self::ENDER_CHEST_SIZE);
        $this->uiInventory = new Inventory(self::UI_SIZE);
        $this->recipeBook = new RecipeBook($this, $session->getServer()->getCraftingManager());
        $this->blockBreaker = new BlockBreaker($this);
        $this->blockPlacer = new BlockPlacer($this);
        $this->bookEditor = new BookEditor($this);
        $this->itemPicker = new ItemPicker($this);
        $this->containerOpener = new ContainerOpener($this);
        $this->itemUser = new ItemUser($this);
        $this->shield = new Shield($this);
        $this->portalTravel = new PortalTravel($this);

        foreach([$this->inventory, $this->armorInventory, $this->offHandInventory, $this->uiInventory] as $inventory){
            $inventory->addListener($this->recipeBook);
        }

        parent::__construct($world, $position, $skin, UUID::fromXuid($identity->xuid));
    }

    /**
     * @return array{World, Vector3, float, float}|null
     */
    public static function getSavedLocation(CompoundTag $data, WorldManager $worldManager) : ?array{
        $position = $data->getListTag("Pos");
        $rotation = $data->getListTag("Rotation");
        $world = $worldManager->getWorld($data->getString("World", ""));
        $dimension = Dimension::tryFrom($data->getInt("DimensionId", 0) ?? 0) ?? Dimension::OVERWORLD;

        if($world !== null){
            $world = $worldManager->getDimensionWorld($world, $dimension);
        }

        if($world === null || $position === null || $position->count() !== 3 || $position->getTagType() !== Tag::TAG_DOUBLE){
            return null;
        }

        [$x, $y, $z] = $position->getAllValues();
        [$yaw, $pitch] = $rotation !== null && $rotation->count() === 2 && $rotation->getTagType() === Tag::TAG_FLOAT ? $rotation->getAllValues() : [0.0, 0.0];
        return [$world, new Vector3($x, $y, $z), $yaw, $pitch];
    }

    public function loadData(CompoundTag $data) : void{
        $this->portalTravel->setSeenEndCredits($data->getByte("SeenCredits", 0) === 1);
        $this->gameMode = GameMode::tryFrom($data->getInt("PlayerGameType", $this->gameMode->value)) ?? $this->gameMode;

        foreach($data->getListTag("ActiveEffects")?->getValue() ?? [] as $tag){
            $effect = $tag instanceof CompoundTag ? Effect::tryFrom($tag->getByte("Id", 0) ?? 0) : null;

            if($effect !== null && !$effect->isInstant() && (($duration = $tag->getInt("Duration", 0) ?? 0) > 0 || $duration === EffectInstance::INFINITE)){
                $this->effects->add(new EffectInstance($effect, $duration, $tag->getByte("Amplifier", 0) ?? 0, $tag->getByte("Ambient", 0) === 1, $tag->getByte("ShowParticles", 1) !== 0), true);
            }
        }

        $this->flying = $this->gameMode->forcesFlying() || ($this->gameMode->allowsFlying() && $data->getByte("Flying", 0) === 1);

        $this->health = max(0.0, min($data->getFloat("Health", $this->maxHealth), $this->maxHealth));
        $this->absorption = max(0.0, $data->getFloat("AbsorptionAmount", 0.0));
        $this->food = max(0, min($data->getInt("FoodLevel", self::MAX_FOOD), self::MAX_FOOD));
        $this->saturation = max(0.0, min($data->getFloat("FoodSaturationLevel", self::DEFAULT_SATURATION), $this->food));
        $this->exhaustion = max(0.0, min($data->getFloat("FoodExhaustionLevel", 0.0), self::MAX_EXHAUSTION));
        $this->air = max(0, min($data->getShort("Air", self::MAX_AIR) ?? self::MAX_AIR, self::MAX_AIR));
        $this->fireTicks = max(0, $data->getShort("Fire", 0) ?? 0);
        $this->xpProgress = max(0.0, min($data->getFloat("XpP", 0.0) ?? 0.0, 1.0));
        $this->xpLevel = max(0, min($data->getInt("XpLevel", 0) ?? 0, self::MAX_XP_LEVEL));
        $this->enchantmentSeed = $data->getInt("EnchantmentSeed") ?? mt_rand();

        if($this->health <= 0){
            $this->resetVitals();
        }

        $spawnWorld = $data->getString("SpawnWorld");

        if($spawnWorld !== null){
            $this->spawnWorldName = $spawnWorld;
            $this->spawnDimension = Dimension::tryFrom($data->getInt("SpawnDimension", 0) ?? 0) ?? Dimension::OVERWORLD;
            $this->spawnPosition = new Vector3($data->getInt("SpawnX", 0) + 0.5, (float) $data->getInt("SpawnY", 0), $data->getInt("SpawnZ", 0) + 0.5);
            $this->spawnAtBed = $data->getByte("SpawnBed", 0) === 1;
        }

        $this->lastDeathWorldName = $data->getString("LastDeathWorld");
        $this->lastDeathDimension = Dimension::tryFrom($data->getInt("LastDeathDimension", 0) ?? 0) ?? Dimension::OVERWORLD;
        [$x, $y, $z] = [$data->getInt("LastDeathX"), $data->getInt("LastDeathY"), $data->getInt("LastDeathZ")];
        $this->lastDeathPosition = $this->lastDeathWorldName !== null && $x !== null && $y !== null && $z !== null ? new Vector3($x, $y, $z) : null;

        $this->firstPlayed = $data->getLong("FirstPlayed", $this->firstPlayed);
        $this->lastPlayed = $data->getLong("LastPlayed", $this->firstPlayed);
        $this->foodTickTimer = max(1, min($data->getInt("FoodTickTimer", 1), 80));
        $this->fallDistance = max(0.0, $data->getFloat("FallDistance", 0.0));

        $this->inventory->setContents(self::readItems($data->getListTag("Inventory"), true, PlayerInventory::SIZE));
        $this->armorInventory->setContents(self::readItems($data->getListTag("Armor"), false, 4));
        $this->offHandInventory->setContents(self::readItems($data->getListTag("Offhand"), false, 1));
        $this->enderInventory->setContents(self::readItems($data->getListTag("EnderChestInventory"), true, self::ENDER_CHEST_SIZE));

        $recipes = $data->getListTag("UnlockedRecipes");

        if($recipes !== null && $recipes->getTagType() === Tag::TAG_STRING){
            $this->recipeBook->load($recipes->getAllValues());
        }

        $this->achievements = [];
        $achievements = $data->getListTag("Achievements");

        if($achievements !== null && $achievements->getTagType() === Tag::TAG_STRING){
            foreach($achievements->getAllValues() as $id){
                if(Achievements::get($id) !== null){
                    $this->achievements[$id] = true;
                }
            }
        }

        $inventoryOptions = $data->getCompoundTag("InventoryOptions");
        $this->inventoryOptions = $inventoryOptions !== null ? InventoryOptions::fromNbt($inventoryOptions) : null;

        $this->furnaceOptions = [];
        $furnaces = $data->getCompoundTag("FurnaceOptions");

        foreach([FurnaceOptions::FURNACE, FurnaceOptions::BLAST_FURNACE, FurnaceOptions::SMOKER] as $type){
            $options = $furnaces?->getCompoundTag("Type" . $type);

            if($options !== null && ($saved = FurnaceOptions::fromNbt($options)) !== null){
                $this->furnaceOptions[$type] = $saved;
            }
        }

        $heldSlot = $data->getInt("SelectedInventorySlot", 0);

        if($heldSlot >= 0 && $heldSlot < PlayerInventory::HOTBAR_SIZE){
            $this->inventory->setHeldSlot($heldSlot);
        }
    }

    public function saveData() : CompoundTag{
        [$world, $position] = $this->dead ? $this->getSpawnLocation() : [$this->world, $this->position];

        $data = new CompoundTag()
            ->setInt("DataVersion", 1)
            ->setString("Name", $this->getName())
            ->setLong("FirstPlayed", $this->firstPlayed)
            ->setLong("LastPlayed", (int) (microtime(true) * 1000))
            ->setString("World", $world->getFolderName())
            ->setInt("DimensionId", $world->getDimension()->value)
            ->setTag("Pos", new ListTag([new DoubleTag($position->x), new DoubleTag($position->y), new DoubleTag($position->z)]))
            ->setTag("Rotation", new ListTag([new FloatTag($this->yaw), new FloatTag($this->pitch)]))
            ->setInt("PlayerGameType", $this->gameMode->value)
            ->setByte("Flying", $this->flying ? 1 : 0)
            ->setByte("SeenCredits", $this->portalTravel->hasSeenEndCredits() ? 1 : 0)
            ->setFloat("Health", $this->dead ? $this->maxHealth : $this->health)
            ->setFloat("AbsorptionAmount", $this->dead ? 0.0 : $this->absorption)
            ->setInt("FoodLevel", $this->dead ? self::MAX_FOOD : $this->food)
            ->setFloat("FoodSaturationLevel", $this->dead ? self::DEFAULT_SATURATION : $this->saturation)
            ->setFloat("FoodExhaustionLevel", $this->dead ? 0.0 : $this->exhaustion)
            ->setShort("Air", $this->dead ? self::MAX_AIR : $this->getAir())
            ->setShort("Fire", $this->dead ? 0 : min($this->fireTicks, 32767))
            ->setFloat("XpP", $this->xpProgress)
            ->setInt("XpLevel", $this->xpLevel)
            ->setInt("EnchantmentSeed", $this->enchantmentSeed)
            ->setInt("FoodTickTimer", $this->dead ? 1 : $this->foodTickTimer)
            ->setFloat("FallDistance", $this->dead ? 0.0 : $this->fallDistance)
            ->setInt("SelectedInventorySlot", $this->inventory->getHeldSlot())
            ->setTag("Inventory", self::writeItems($this->inventory, true))
            ->setTag("Armor", self::writeItems($this->armorInventory, false))
            ->setTag("Offhand", self::writeItems($this->offHandInventory, false))
            ->setTag("EnderChestInventory", self::writeItems($this->enderInventory, true))
            ->setTag("UnlockedRecipes", new ListTag(array_map(fn(string $id) => new StringTag($id), $this->recipeBook->getUnlocked()), Tag::TAG_STRING))
            ->setTag("Achievements", new ListTag(array_map(fn(string $id) => new StringTag($id), $this->getAchievements()), Tag::TAG_STRING))
            ->setTag("ActiveEffects", $this->saveEffects());

        if($this->spawnPosition !== null && $this->spawnWorldName !== null){
            $data->setString("SpawnWorld", $this->spawnWorldName)
                ->setInt("SpawnDimension", $this->spawnDimension->value)
                ->setInt("SpawnX", $this->spawnPosition->getFloorX())
                ->setInt("SpawnY", $this->spawnPosition->getFloorY())
                ->setInt("SpawnZ", $this->spawnPosition->getFloorZ())
                ->setByte("SpawnBed", $this->spawnAtBed ? 1 : 0);
        }

        if($this->lastDeathPosition !== null && $this->lastDeathWorldName !== null){
            $data->setString("LastDeathWorld", $this->lastDeathWorldName)
                ->setInt("LastDeathDimension", $this->lastDeathDimension->value)
                ->setInt("LastDeathX", $this->lastDeathPosition->getFloorX())
                ->setInt("LastDeathY", $this->lastDeathPosition->getFloorY())
                ->setInt("LastDeathZ", $this->lastDeathPosition->getFloorZ());
        }

        if($this->inventoryOptions !== null){
            $data->setTag("InventoryOptions", $this->inventoryOptions->toNbt());
        }

        if($this->furnaceOptions !== []){
            $furnaces = new CompoundTag();

            foreach($this->furnaceOptions as $type => $options){
                $furnaces->setTag("Type" . $type, $options->toNbt());
            }

            $data->setTag("FurnaceOptions", $furnaces);
        }

        return $data;
    }

    private function saveEffects() : ListTag{
        $list = [];

        foreach($this->dead ? [] : $this->effects->all() as $effect){
            $list[] = new CompoundTag()
                ->setByte("Id", $effect->getEffect()->value)
                ->setByte("Amplifier", $effect->getAmplifier())
                ->setInt("Duration", $effect->getDuration())
                ->setByte("Ambient", $effect->isAmbient() ? 1 : 0)
                ->setByte("ShowParticles", $effect->isVisible() ? 1 : 0);
        }

        return new ListTag($list, Tag::TAG_COMPOUND);
    }

    public function getFirstPlayed() : ?int{
        return $this->firstPlayed;
    }

    public function getLastPlayed() : ?int{
        return $this->lastPlayed;
    }

    public function hasPlayedBefore() : bool{
        return $this->lastPlayed - $this->firstPlayed > 1;
    }

    public function getName() : string{
        return $this->identity->username;
    }

    public function getXuid() : string{
        return $this->identity->xuid;
    }

    public function getNameTag() : string{
        return $this->getName();
    }

    public function getDeviceOs() : int{
        $deviceOs = $this->identity->clientData->DeviceOS ?? -1;
        return is_int($deviceOs) ? $deviceOs : -1;
    }

    public function getIdentity() : AuthenticatedLogin{
        return $this->identity;
    }

    private static function writeItems(Inventory $inventory, bool $withSlots) : ListTag{
        $list = new ListTag([], Tag::TAG_COMPOUND);

        foreach($inventory->getContents(!$withSlots) as $slot => $item){
            $list->push(ItemSerializer::serialize($item, $withSlots ? $slot : null));
        }

        return $list;
    }

    /**
     * @return array<int, Item>
     */
    private static function readItems(?ListTag $list, bool $withSlots, int $size) : array{
        $items = [];

        foreach($list?->getValue() ?? [] as $index => $entry){
            if(!$entry instanceof CompoundTag){
                continue;
            }

            try{
                $slot = $withSlots ? ($entry->getByte("Slot", -1) ?? -1) : $index;
                $item = ItemSerializer::deserialize($entry);
            }catch(NbtException){
                continue;
            }

            if($slot >= 0 && $slot < $size && !$item->isNull()){
                $items[$slot] = $item;
            }
        }

        return $items;
    }

    public function getInventory() : PlayerInventory{
        return $this->inventory;
    }

    public function getInventoryOptions() : ?InventoryOptions{
        return $this->inventoryOptions;
    }

    /**
     * Stores the inventory preferences and syncs them to the active client.
     */
    public function setInventoryOptions(InventoryOptions $options, bool $send = true) : void{
        $this->inventoryOptions = $options;

        if($send && $this->spawned){
            $this->session->sendDataPacket(SetPlayerInventoryOptionsPacket::create($options));
        }
    }

    public function getFurnaceOptions(int $type) : ?FurnaceOptions{
        return $this->furnaceOptions[$type] ?? null;
    }

    /**
     * Stores the recipe book preferences for one furnace type.
     */
    public function setFurnaceOptions(int $type, FurnaceOptions $options, bool $send = true) : void{
        if($type < FurnaceOptions::FURNACE || $type > FurnaceOptions::SMOKER){
            throw new InvalidArgumentException("Invalid furnace type {$type}");
        }

        $this->furnaceOptions[$type] = $options;

        if($send && $this->spawned){
            $this->session->sendDataPacket(SetPlayerFurnaceOptionsPacket::create($type, $options));
        }
    }

    public function getArmorInventory() : ArmorInventory{
        return $this->armorInventory;
    }

    public function getOffHandInventory() : Inventory{
        return $this->offHandInventory;
    }

    public function getEnderInventory() : Inventory{
        return $this->enderInventory;
    }

    public function getUIInventory() : Inventory{
        return $this->uiInventory;
    }

    public function getRecipeBook() : RecipeBook{
        return $this->recipeBook;
    }

    public function hasAchievement(string $id) : bool{
        return isset($this->achievements[$id]);
    }

    /**
     * @return list<string>
     */
    public function getAchievements() : array{
        return array_keys($this->achievements);
    }

    /**
     * Awards a RaspberryX achievement once its prerequisite has been earned.
     */
    public function awardAchievement(string $id) : bool{
        $achievement = Achievements::get($id);

        if($achievement === null || $this->hasAchievement($id)){
            return false;
        }

        [$name, $required] = $achievement;

        if($required !== null && !$this->hasAchievement($required)){
            return false;
        }

        $this->achievements[$id] = true;
        $bedrockId = Achievements::getBedrockId($id);

        if($bedrockId !== null){
            $this->sendBedrockAchievement($bedrockId);
        }

        $server = $this->session->getServer();
        $server->broadcastMessage($server->getLanguage()->translate("achievement.earned", [
            "player" => $this->getName(),
            "achievement" => TextFormat::GREEN . "[" . $name . "]" . TextFormat::RESET
        ]));
        return true;
    }

    /**
     * Requests a Bedrock achievement for this player's current session.
     */
    public function sendBedrockAchievement(int $id) : bool{
        if($id < 0 || $id > 0x7fffffff){
            throw new InvalidArgumentException("Invalid Bedrock achievement ID {$id}");
        }

        if(!$this->session->canSendBedrockAchievements()){
            return false;
        }

        $this->session->sendDataPacket(AwardAchievementPacket::create($id));
        return true;
    }

    public function getBlockBreaker() : BlockBreaker{
        return $this->blockBreaker;
    }

    /**
     * @internal
     */
    public function getBookEditor() : BookEditor{
        return $this->bookEditor;
    }

    public function pickBlock(int $x, int $y, int $z, bool $withData = false) : bool{
        return $this->itemPicker->pickBlock($x, $y, $z, $withData);
    }

    public function pickActor(int $actorId) : bool{
        return $this->itemPicker->pickActor($actorId);
    }

    public function getBlockPlacer() : BlockPlacer{
        return $this->blockPlacer;
    }

    public function getContainerOpener() : ContainerOpener{
        return $this->containerOpener;
    }

    /**
     * Shows an inventory in a chest screen. The caller keeps ownership of the inventory.
     * Returns whether the screen request was sent.
     */
    public function openVirtualContainer(Inventory $inventory, string $title = "") : bool{
        return !$this->portalTravel->isInPortal() &&
            ($this->session->getInventoryManager()?->openVirtualContainer($inventory, $title) ?? false);
    }

    public function openMountInventory(Entity&Rideable $mount, MountInventory $inventory) : bool{
        return !$this->portalTravel->isInPortal() &&
            ($this->session->getInventoryManager()?->openMountInventory($mount, $inventory) ?? false);
    }

    public function closeMountInventory() : bool{
        $manager = $this->session->getInventoryManager();

        if($manager?->getWindow()?->getType() !== ContainerWindow::TYPE_HORSE){
            return false;
        }

        $manager->closeWindow(true);
        return true;
    }

    /**
     * @param list<TradeOffer> $offers
     */
    public function openTrade(Entity $merchant, array $offers, string $title = "Trading") : bool{
        return !$this->portalTravel->isInPortal() &&
            ($this->session->getInventoryManager()?->openTrade($merchant, $offers, $title) ?? false);
    }

    public function refreshTradeOffers() : bool{
        return $this->session->getInventoryManager()?->sendTradeOffers() ?? false;
    }

    public function closeTrade() : bool{
        $manager = $this->session->getInventoryManager();

        if(!$manager?->getWindow() instanceof TradeWindow){
            return false;
        }

        $manager->closeWindow(true);
        return true;
    }

    public function getVirtualContainer() : ?Inventory{
        return $this->session->getInventoryManager()?->getVirtualContainer();
    }

    /**
     * Requests closure of the screen. InventoryCloseEvent fires when closure finishes.
     */
    public function closeVirtualContainer() : bool{
        return $this->session->getInventoryManager()?->closeVirtualContainer() ?? false;
    }

    public function getStonecutterRecipeIndex() : ?int{
        return $this->session->getInventoryManager()?->getStonecutterRecipeIndex();
    }

    public function setStonecutterRecipeIndex(int $index) : bool{
        return $this->session->getInventoryManager()?->setStonecutterRecipeIndex($index) ?? false;
    }

    public function getItemUser() : ItemUser{
        return $this->itemUser;
    }

    public function getVehicle() : ?Rideable{
        return $this->vehicle;
    }

    /**
     * @internal
     */
    public function setVehicle(?Rideable $vehicle) : void{
        $this->vehicle = $vehicle;
        if($vehicle !== null){
            $this->setGliding(false);
        }
        $this->minecartStart = $vehicle instanceof Minecart && !$this->hasAchievement(Achievements::ON_A_RAIL) ? $vehicle->getPosition() : null;
        $this->fallDistance = 0.0;
        $this->broadcastEffectVisuals();
    }

    public function dismountVehicle() : void{
        $this->vehicle?->removePassenger($this);
    }

    /**
     * @internal
     */
    public function onVehicleMoved() : void{
        $this->fallDistance = 0.0;

        if($this->minecartStart !== null && $this->vehicle instanceof Minecart){
            $position = $this->vehicle->getPosition();
            $dx = $position->x - $this->minecartStart->x;
            $dz = $position->z - $this->minecartStart->z;

            if($dx * $dx + $dz * $dz >= 1000 * 1000 && $this->awardAchievement(Achievements::ON_A_RAIL)){
                $this->minecartStart = null;
            }
        }
    }

    public function getMovementCheck() : MovementCheck{
        return $this->movementCheck ??= new MovementCheck($this);
    }

    public function getXpLevel() : int{
        return $this->xpLevel;
    }

    public function getXpProgress() : float{
        return $this->xpProgress;
    }

    /**
     * Experience points needed to get from $level to the next level.
     */
    public static function getXpToNextLevel(int $level) : int{
        return match(true){
            $level >= 30 => 9 * $level - 158,
            $level >= 15 => 5 * $level - 38,
            default => 2 * $level + 7
        };
    }

    /**
     * Gives experience points, with the pickup sound, and the level up sound every 5 levels.
     */
    public function addXp(int $amount) : void{
        if($amount <= 0 || $this->xpLevel >= self::MAX_XP_LEVEL){
            return;
        }

        $event = new PlayerExperienceChangeEvent($this, $amount);
        $event->call();
        $amount = $event->getAmount();

        if($event->isCancelled() || $amount <= 0){
            return;
        }

        $oldLevel = $this->xpLevel;
        $points = $this->xpProgress * self::getXpToNextLevel($this->xpLevel) + $amount;

        while($this->xpLevel < self::MAX_XP_LEVEL && $points >= self::getXpToNextLevel($this->xpLevel)){
            $points -= self::getXpToNextLevel($this->xpLevel);
            ++$this->xpLevel;
        }

        $this->xpProgress = $this->xpLevel >= self::MAX_XP_LEVEL ? 0.0 : min($points / self::getXpToNextLevel($this->xpLevel), 1.0);

        $position = $this->getPosition();
        $this->session->sendDataPacket(LevelEventPacket::create(LevelEvent::SOUND_EXPERIENCE_ORB_PICKUP, $position->x, $position->y, $position->z));

        if(intdiv($this->xpLevel, 5) > intdiv($oldLevel, 5)){
            $this->session->sendDataPacket(LevelSoundEventPacket::create(LevelSoundEvent::LEVELUP, $position->x, $position->y, $position->z, 0x10000000 * intdiv(min(30, $this->xpLevel), 5)));
        }

        $this->session->sendAttributes();
    }

    public function addXpLevels(int $levels) : void{
        if($levels <= 0){
            return;
        }

        $oldLevel = $this->xpLevel;
        $this->xpLevel = min(self::MAX_XP_LEVEL, $this->xpLevel + $levels);

        if(intdiv($this->xpLevel, 5) > intdiv($oldLevel, 5)){
            $position = $this->getPosition();
            $this->session->sendDataPacket(LevelSoundEventPacket::create(LevelSoundEvent::LEVELUP, $position->x, $position->y, $position->z, 0x10000000 * intdiv(min(30, $this->xpLevel), 5)));
        }

        $this->session->sendAttributes();
    }

    /**
     * Takes levels for an enchant or an anvil, keeping the progress to the next level.
     */
    public function takeXpLevels(int $levels) : void{
        $this->xpLevel = max(0, $this->xpLevel - $levels);
        $this->session->sendAttributes();
    }

    public function getEnchantmentSeed() : int{
        return $this->enchantmentSeed;
    }

    public function resetEnchantmentSeed() : void{
        $this->enchantmentSeed = mt_rand();
    }

    public function isDraggingCursorItem() : bool{
        return $this->draggingCursorItem;
    }

    /**
     * @internal
     */
    public function updateCursorItemDrag(bool $dragging) : void{
        if($this->draggingCursorItem === $dragging){
            return;
        }

        $this->draggingCursorItem = $dragging;
        (new InventoryCursorDragEvent($this, $dragging))->call();
    }

    public function moveUIItemsToInventory() : void{
        foreach($this->uiInventory->getContents() as $slot => $item){
            $this->uiInventory->clear($slot);

            foreach($this->inventory->addItem($item) as $leftover){
                $this->dropItem($leftover);
            }
        }

        $this->updateCursorItemDrag(false);
    }

    public function dropItem(Item $item) : ?ItemEntity{
        $yaw = deg2rad($this->yaw);
        $pitch = deg2rad($this->pitch);
        $speed = 0.3;

        $motion = new Vector3(-sin($yaw) * cos($pitch) * $speed, -sin($pitch) * $speed + 0.1, cos($yaw) * cos($pitch) * $speed);

        return $this->world->dropItem($this->getEyePosition()->add(0, -0.3, 0), $item, $motion, ItemEntity::THROWN_PICKUP_DELAY);
    }

    public function dropInventory() : void{
        $this->moveUIItemsToInventory();

        $items = [];

        foreach([$this->inventory, $this->armorInventory, $this->offHandInventory] as $inventory){
            $items = [...$items, ...$inventory->getContents()];
            $inventory->clearAll();
        }

        foreach($items as $item){
            if(!$item->hasEnchantment(Enchantment::VANISHING)){
                $this->world->dropItem($this->position, $item);
            }
        }
    }

    /**
     * Shows the item in the player's hand to everyone who can see them.
     */
    public function broadcastHeldItem() : void{
        foreach($this->viewers as $viewer){
            $viewer->getNetworkSession()->sendHeldItem($this);
        }
    }

    public function swingArm(string $source) : void{
        $packet = AnimatePacket::create(AnimatePacket::ACTION_SWING_ARM, $this->getId(), $source);

        foreach($this->viewers as $viewer){
            $viewer->getNetworkSession()->sendDataPacket($packet);
        }
    }

    private function swingAttack() : void{
        $this->shield->onAttack();
        $this->updateShield();
        $this->swingArm(AnimatePacket::SWING_ATTACK);
    }

    public function broadcastOffHandItem() : void{
        foreach($this->viewers as $viewer){
            $viewer->getNetworkSession()->sendOffHandItem($this);
        }
    }

    /**
     * Shows the player's armor to everyone who can see them.
     */
    public function broadcastArmor() : void{
        foreach($this->viewers as $viewer){
            $viewer->getNetworkSession()->sendArmor($this);
        }
    }

    public function isArmorVisible() : bool{
        return $this->armorVisible;
    }

    public function setArmorVisible(bool $visible) : void{
        if($this->armorVisible !== $visible){
            $this->armorVisible = $visible;
            $this->broadcastArmor();
        }
    }

    public function getServer() : Server{
        return $this->session->getServer();
    }

    public function getNetworkSession() : NetworkSession{
        return $this->session;
    }

    public function supportsClientChunkCache() : bool{
        return $this->session->supportsClientChunkCache();
    }

    public function isClientChunkCacheEnabled() : bool{
        return $this->session->isClientChunkCacheEnabled();
    }

    public function setClientChunkCacheEnabled(bool $enabled) : void{
        $this->session->setClientChunkCacheEnabled($enabled);
    }

    public function isSubChunkRequestsEnabled() : bool{
        return $this->session->isSubChunkRequestsEnabled();
    }

    public function setSubChunkRequestsEnabled(bool $enabled) : void{
        $this->session->setSubChunkRequestsEnabled($enabled);
    }

    public function getNetworkLatency() : ?int{
        return $this->session->getNetworkLatency();
    }

    public function sendServerStats() : bool{
        $latency = $this->getNetworkLatency();

        if($latency === null){
            return false;
        }

        $this->session->sendDataPacket(new ServerStatsPacket($this->getServer()->getTickTime(), (float) $latency));
        return true;
    }

    public function sendTrimData(TrimDataPacket $data) : bool{
        if(!$this->spawned || !$this->isOnline()){
            return false;
        }

        $this->session->sendDataPacket($data);
        return true;
    }

    public function sendEnvironmentAttributeLayers(EnvironmentAttributeLayer ...$layers) : bool{
        return $this->sendAttributeLayerPacket(ClientboundAttributeLayerSyncPacket::updateLayers(...$layers));
    }

    public function setEnvironmentAttributeLayerSettings(string $layerName, Dimension $dimension, EnvironmentAttributeLayerSettings $settings) : bool{
        return $this->sendAttributeLayerPacket(ClientboundAttributeLayerSyncPacket::updateSettings($layerName, $dimension, $settings));
    }

    public function setEnvironmentAttributes(string $layerName, Dimension $dimension, EnvironmentAttribute ...$attributes) : bool{
        return $this->sendAttributeLayerPacket(ClientboundAttributeLayerSyncPacket::updateEnvironment($layerName, $dimension, ...$attributes));
    }

    public function removeEnvironmentAttributes(string $layerName, Dimension $dimension, string ...$attributeNames) : bool{
        return $this->sendAttributeLayerPacket(ClientboundAttributeLayerSyncPacket::removeEnvironment($layerName, $dimension, ...$attributeNames));
    }

    private function sendAttributeLayerPacket(ClientboundAttributeLayerSyncPacket $packet) : bool{
        if(!$this->spawned || !$this->isOnline()){
            return false;
        }

        $this->session->sendDataPacket($packet);
        return true;
    }

    public function sendWorldClockRegistry(WorldClock ...$clocks) : bool{
        $overworld = WorldClock::overworld($this->getWorld()->getWorldClockState());
        $ids = [$overworld->state->clockId => true];
        $names = [$overworld->name => true];

        foreach($clocks as $clock){
            if(isset($ids[$clock->state->clockId]) || isset($names[$clock->name])){
                throw new InvalidArgumentException("Duplicate world clock ID or name");
            }

            $ids[$clock->state->clockId] = true;
            $names[$clock->name] = true;
        }

        return $this->sendWorldClockPacket(new SyncWorldClocksPacket(WorldClockOperation::INITIALIZE_REGISTRY, [$overworld, ...$clocks]));
    }

    public function syncWorldClockStates(WorldClockState ...$states) : bool{
        return $this->sendWorldClockPacket(new SyncWorldClocksPacket(WorldClockOperation::SYNC_STATE, $states));
    }

    public function addWorldClockMarkers(int $clockId, WorldClockMarker ...$markers) : bool{
        return $this->sendWorldClockPacket(new SyncWorldClocksPacket(WorldClockOperation::ADD_MARKERS, $markers, $clockId));
    }

    public function removeWorldClockMarkers(int $clockId, int ...$markerIds) : bool{
        return $this->sendWorldClockPacket(new SyncWorldClocksPacket(WorldClockOperation::REMOVE_MARKERS, $markerIds, $clockId));
    }

    private function sendWorldClockPacket(SyncWorldClocksPacket $packet) : bool{
        if($this->session->getState() !== NetworkSession::STATE_IN_GAME){
            return false;
        }

        $this->session->sendDataPacket($packet);
        return true;
    }

    public function hasReportedResourcePacksReady() : bool{
        return $this->session->hasReportedResourcePacksReady();
    }

    /**
     * @return array<string, ResourcePack>
     */
    public function getAppliedResourcePacks() : array{
        return $this->session->getAppliedResourcePacks();
    }

    public function sendTickingAreasLoadStatus(bool $waitingForPreload) : bool{
        return $this->session->sendTickingAreasLoadStatus($waitingForPreload);
    }

    public function setSkin(Skin $skin) : void{
        $skin->validate();
        $this->skin = clone $skin;
        $this->skin->primaryUser = false;
        $this->skin->overrideAppearance = true;

        if($this->session->getState() === NetworkSession::STATE_IN_GAME){
            $packet = new PlayerSkinPacket($this->getUuid(), clone $this->skin);

            foreach($this->getServer()->getInGamePlayers() as $viewer){
                $viewer->getNetworkSession()->sendDataPacket($packet);
            }
        }
    }

    public function areCommandsEnabled() : bool{
        return $this->commandsEnabled;
    }

    /**
     * Enables or disables slash command requests from this player's client for this session.
     */
    public function setCommandsEnabled(bool $enabled) : void{
        if($enabled === $this->commandsEnabled){
            return;
        }

        $this->commandsEnabled = $enabled;

        if($this->session->getState() >= NetworkSession::STATE_LOADING){
            $this->session->sendDataPacket(new SetCommandsEnabledPacket($enabled));

            if($this->session->getState() === NetworkSession::STATE_IN_GAME){
                $this->session->sendAvailableCommands();
            }
        }
    }

    /**
     * Returns the client's reported graphics mode, or null until known.
     */
    public function getGraphicsMode() : ?GraphicsMode{
        return $this->graphicsMode;
    }

    /**
     * Returns the client's reported profanity filter preference, or null until known.
     */
    public function getFilterProfanity() : ?bool{
        return $this->filterProfanity;
    }

    /**
     * @internal
     */
    public function updateClientOptions(?GraphicsMode $mode, ?bool $filterProfanity) : void{
        $mode ??= $this->graphicsMode;
        $filterProfanity ??= $this->filterProfanity;

        if($mode === $this->graphicsMode && $filterProfanity === $this->filterProfanity){
            return;
        }

        $oldMode = $this->graphicsMode;
        $oldFilterProfanity = $this->filterProfanity;
        $this->graphicsMode = $mode;
        $this->filterProfanity = $filterProfanity;
        (new PlayerClientOptionsChangeEvent($this, $oldMode, $oldFilterProfanity, $mode, $filterProfanity))->call();
    }

    public function getShowNameTags() : bool{
        return $this->showNameTags;
    }

    public function setShowNameTags(bool $showNameTags) : void{
        if($this->showNameTags !== $showNameTags){
            $this->showNameTags = $showNameTags;

            if($this->spawned){
                $this->session->sendAdventureSettings();
            }
        }
    }

    public function getAutoJump() : bool{
        return $this->autoJump;
    }

    public function setAutoJump(bool $autoJump) : void{
        if($this->autoJump !== $autoJump){
            $this->autoJump = $autoJump;

            if($this->spawned){
                $this->session->sendAdventureSettings();
            }
        }
    }

    public function getGameMode() : GameMode{
        return $this->gameMode;
    }

    /**
     * Changes the game mode, tells the client and shows or hides the player for others (spectators
     * are only seen by other spectators).
     */
    public function setGameMode(GameMode $gameMode) : void{
        if($gameMode === $this->gameMode){
            return;
        }

        $event = new PlayerGameModeChangeEvent($this, $gameMode);
        $event->call();

        if($event->isCancelled()){
            return;
        }

        $this->blockBreaker->abort();
        $this->gameMode = $gameMode;
        $this->flying = $gameMode->forcesFlying() || ($this->flying && $this->getAllowFlight());
        if($this->flying || !$gameMode->allowsInteraction()){
            $this->setGliding(false);
        }
        $this->movementCheck?->reset();

        if($this->spawned){
            $this->session->sendGameMode();
            $this->updateVisibility();
        }
    }

    public function getAllowFlight() : bool{
        return $this->gameMode->forcesFlying() || ($this->allowFlight ?? $this->gameMode->allowsFlying());
    }

    /**
     * Overrides the game mode's flight permission for this session. Null restores the default.
     */
    public function setAllowFlight(?bool $allowFlight) : void{
        if($this->allowFlight === $allowFlight){
            return;
        }

        $this->allowFlight = $allowFlight;

        if($this->flying && !$this->getAllowFlight()){
            $this->setFlying(false);
        }elseif($this->spawned){
            $this->session->sendAbilities(true);
        }
    }

    public function isFlying() : bool{
        return $this->flying;
    }

    /**
     * Starts or stops flying. Starting requires flight permission. Spectators always fly.
     *
     * @return bool false when the requested state is disallowed
     */
    public function setFlying(bool $flying) : bool{
        if(($flying && !$this->getAllowFlight()) || (!$flying && $this->gameMode->forcesFlying())){
            return false;
        }

        $changed = $flying !== $this->flying;
        $this->flying = $flying;

        if($flying){
            $this->setGliding(false);
        }

        if($changed){
            $this->movementCheck?->reset();
        }

        if($this->spawned){
            $this->session->sendAbilities($changed);
        }

        return true;
    }

    /**
     * @internal
     */
    public function onClientFlightToggle(bool $flying) : void{
        if($flying !== $this->flying && ($this->getAllowFlight() || !$flying)){
            $event = new PlayerToggleFlightEvent($this, $flying);
            $event->call();

            if($event->isCancelled()){
                $this->session->sendAbilities();
                return;
            }
        }

        if($flying && !$this->getAllowFlight()){
            if($this->allowFlight === false){
                $this->session->sendAbilities();
                return;
            }

            if($this->session->getServer()->isCheatsAllowed()){
                $this->flying = true;
                return;
            }

            $this->kickForFlying();
            return;
        }

        if(!$this->setFlying($flying)){
            $this->session->sendAbilities();
        }
    }

    /**
     * @internal
     */
    public function kickForFlying() : void{
        $server = $this->session->getServer();
        $server->getLogger()->info($server->getLanguage()->translate("player.kicked.flying", ["player" => $this->getName()]));
        $this->kick($server->getLanguage()->translate("disconnect.flying"));
    }

    public function isVisibleTo(Player $player) : bool{
        return !$this->dead && ($this->gameMode->isVisible() || !$player->getGameMode()->isVisible());
    }

    protected function doTeleport(Vector3 $position, ?float $yaw, ?float $pitch, ?World $world) : void{
        $this->blockBreaker->abort();
        $this->dismountVehicle();
        $this->itemUser->stopRiptide();
        $this->setGliding(false);
        $changesWorld = $world !== null && $world !== $this->world;

        if($changesWorld){
            foreach($this->world->getEntities() as $entity){
                $entity->despawnFrom($this);
            }
        }

        $this->leaveBed(false);

        parent::doTeleport($position, $yaw, $pitch, $world);
        $this->fallDistance = 0.0;
        $this->windChargeFallOrigin = null;
        $this->clientMotionX = 0.0;
        $this->clientMotionY = 0.0;
        $this->clientMotionZ = 0.0;
        $this->movementCheck?->reset();

        if($this->spawned){
            $this->session->onTeleport($changesWorld);
        }

        if($changesWorld){
            $this->updateVisibility();
        }
    }

    public function getLastDeathPosition() : ?Vector3{
        return $this->lastDeathPosition;
    }

    public function getLastDeathWorldName() : ?string{
        return $this->lastDeathWorldName;
    }

    public function getLastDeathDimension() : Dimension{
        return $this->lastDeathDimension;
    }

    /**
     * The player's own spawn point, null when they use the world spawn.
     */
    public function getSpawnPosition() : ?Vector3{
        return $this->spawnPosition;
    }

    /**
     * @return array{World, Vector3}
     */
    public function getSpawnLocation() : array{
        $spawn = $this->getPersonalSpawnLocation();

        if($spawn !== null){
            return $spawn;
        }

        $world = $this->session->getServer()->getWorldManager()->getDefaultWorld();
        return [$world, $world->getSpawnPosition()];
    }

    /**
     * The player's saved spawn, when its world is available.
     *
     * @return array{World, Vector3}|null
     */
    public function getPersonalSpawnLocation() : ?array{
        if($this->spawnPosition === null || $this->spawnWorldName === null){
            return null;
        }

        $worldManager = $this->session->getServer()->getWorldManager();
        $world = $worldManager->getWorld($this->spawnWorldName);
        return $world === null ? null : [$worldManager->getDimensionWorld($world, $this->spawnDimension), $this->spawnPosition];
    }

    public function isSpawnAtBed() : bool{
        return $this->spawnAtBed;
    }

    /**
     * @param Vector3|null $position
     * @param World|null $world
     * @param bool $bed
     */
    public function setSpawnPosition(?Vector3 $position, ?World $world = null, bool $bed = false) : void{
        if($position === null){
            $this->spawnPosition = null;
            $this->spawnWorldName = null;
            $this->spawnDimension = Dimension::OVERWORLD;
            $this->spawnAtBed = false;
        }else{
            $this->spawnPosition = new Vector3($position->getFloorX() + 0.5, (float) $position->getFloorY(), $position->getFloorZ() + 0.5);
            $this->spawnWorldName = ($world ?? $this->world)->getFolderName();
            $this->spawnDimension = ($world ?? $this->world)->getDimension();
            $this->spawnAtBed = $bed;
        }

        if($this->spawned){
            $this->session->sendSpawnPositions();
        }
    }

    public function isSleeping() : bool{
        return $this->sleepingAt !== null;
    }

    public function getSleepingPosition() : ?Vector3{
        return $this->sleepingAt;
    }

    public function getSleepTicks() : int{
        return $this->sleepTicks;
    }

    public function sleep(Vector3 $bed) : bool{
        $this->leaveBed(false);

        $bed = new Vector3($bed->getFloorX(), $bed->getFloorY(), $bed->getFloorZ());
        $event = new PlayerBedEnterEvent($this, $bed);
        $event->call();

        if($event->isCancelled() || $this->closed || $this->dead){
            return false;
        }

        $this->sleepingAt = $bed;
        $this->sleepTicks = 0;
        $this->sprinting = false;

        Beds::setOccupied($this->world, $bed->getFloorX(), $bed->getFloorY(), $bed->getFloorZ(), true);

        $this->move($bed->add(0.5, 0.5625, 0.5), $this->yaw, $this->pitch);
        $this->movementCheck?->reset();
        $this->broadcastEffectVisuals();

        $this->world->getSleeping()->onSleep($this);

        return true;
    }

    public function wake() : void{
        $this->leaveBed(true);
    }

    private function leaveBed(bool $standUp) : void{
        $bed = $this->sleepingAt;

        if($bed === null){
            return;
        }

        $this->sleepingAt = null;
        $this->sleepTicks = 0;

        Beds::setOccupied($this->world, $bed->getFloorX(), $bed->getFloorY(), $bed->getFloorZ(), false);

        $packet = AnimatePacket::create(AnimatePacket::ACTION_STOP_SLEEP, $this->getId());
        $this->session->sendDataPacket($packet);

        foreach($this->viewers as $viewer){
            $viewer->getNetworkSession()->sendDataPacket($packet);
        }

        $this->broadcastEffectVisuals();

        if($standUp){
            $position = Beds::findStandUpSpot($this->world, $bed->getFloorX(), $bed->getFloorY(), $bed->getFloorZ());

            if($position !== null){
                $this->move($position, $this->yaw, $this->pitch);

                if($this->spawned){
                    $this->session->onTeleport(false);
                }
            }
        }

        $this->movementCheck?->reset();

        new PlayerBedLeaveEvent($this, $bed)->call();
    }

    public function isDead() : bool{
        return $this->dead;
    }

    public function kill() : void{
        if($this->isAlive() && !$this->dead){
            $this->lastDamageSource = new DamageSource(DamageSource::CAUSE_SUICIDE, $this->getHealth());
            parent::kill();
        }
    }

    public function killWithCause(string $cause) : void{
        if(!$this->dead && $this->isAlive()){
            $this->deathCause = $cause;
            $this->kill();
        }
    }

    protected function canBeDamagedBy(DamageSource $source) : bool{
        return !$this->dead && (!$this->gameMode->isInvulnerable() || $source->bypassesGameMode()) && parent::canBeDamagedBy($source);
    }

    /**
     * Mobs hit harder in harder worlds: half and one more on easy, half again on hard, not at
     * all in peaceful.
     */
    protected function reduceDamage(DamageSource $source) : float{
        $attacker = $source->getAttacker();

        if($attacker instanceof Living && !$attacker instanceof self){
            $amount = $source->getAmount();

            $source->setAmount(match($this->session->getServer()->getDifficulty()){
                Difficulty::PEACEFUL => 0.0,
                Difficulty::EASY => min($amount / 2 + 1, $amount),
                Difficulty::NORMAL => $amount,
                Difficulty::HARD => $amount * 1.5
            });
        }

        return $source->getAmount() > 0.0 && $this->tryBlockDamage($source) ? 0.0 : parent::reduceDamage($source);
    }

    public function onEffectAdded(EffectInstance $effect, ?EffectInstance $old) : void{
        parent::onEffectAdded($effect, $old);

        if($this->spawned){
            $this->session->sendEffect($old === null ? MobEffectPacket::EVENT_ADD : MobEffectPacket::EVENT_UPDATE, $effect);
            $this->broadcastEffectVisuals();
        }
    }

    public function onEffectRemoved(EffectInstance $effect) : void{
        parent::onEffectRemoved($effect);

        if($this->spawned){
            $this->session->sendEffect(MobEffectPacket::EVENT_REMOVE, $effect);
            $this->broadcastEffectVisuals();
        }
    }

    /**
     * Others see effect particles and invisibility through the player's metadata.
     */
    private function broadcastEffectVisuals() : void{
        $this->session->sendOwnMetadata();

        foreach($this->viewers as $viewer){
            $viewer->getNetworkSession()->sendHumanMetadata($this);
        }
    }

    protected function onDamaged(DamageSource $source) : void{
        $this->wake();
        $this->session->sendActorEvent($this, ActorEventPacket::HURT);

        foreach($this->viewers as $viewer){
            $viewer->getNetworkSession()->sendActorEvent($this, ActorEventPacket::HURT);
        }

        if($source->isReducedByArmor()){
            $this->exhaust(0.1);
        }
    }

    protected function tryPreventDeath(DamageSource $source) : bool{
        if($source->bypassesGameMode()){
            return false;
        }

        $inventory = $this->offHandInventory;
        $slot = 0;
        $totem = $inventory->getItem($slot);

        if($totem->getId() !== ItemIds::TOTEM_OF_UNDYING){
            $inventory = $this->inventory;
            $slot = $this->inventory->getHeldSlot();
            $totem = $inventory->getItem($slot);
        }

        if($totem->getId() !== ItemIds::TOTEM_OF_UNDYING){
            return false;
        }

        // Let the activation animation start while the client can still see the held totem.
        $this->broadcastNear($this, ActorEventPacket::create($this->id, ActorEventPacket::TOTEM_ACTIVATE));
        $totem->pop();
        $inventory->setItem($slot, $totem);

        $this->setHealth(1.0);
        $this->effects->clear();
        $this->extinguish();
        $this->effects->add(new EffectInstance(Effect::REGENERATION, 900, 1));
        $this->effects->add(new EffectInstance(Effect::FIRE_RESISTANCE, 800, 0));
        $this->effects->add(new EffectInstance(Effect::ABSORPTION, 100, 1));
        $this->broadcastNear($this, LevelEventPacket::create(LevelEvent::SOUND_TOTEM_USED, $this->position->x, $this->position->y, $this->position->z));

        return true;
    }

    /**
     * Creative and spectator players never get hungry.
     */
    public function exhaust(float $amount) : void{
        if($this->gameMode->isInvulnerable()){
            return;
        }

        if(PlayerExhaustEvent::hasHandlers()){
            $event = new PlayerExhaustEvent($this, $amount);
            $event->call();

            if($event->isCancelled()){
                return;
            }

            $amount = $event->getAmount();
        }

        parent::exhaust($amount);
    }

    protected function onDeath() : void{
        $this->blockBreaker->abort();
        $this->itemUser->stopRiptide();
        $this->itemUser->cancelUse();
        $source = $this->lastDamageSource;
        $cause = $this->deathCause ?? $source?->getDeathMessageKey() ?? "death.attack.generic";
        $parameters = [$this->getName()];

        if($this->deathCause === null && ($attacker = $source?->getAttackerName()) !== null){
            $parameters[] = $attacker;
        }

        $position = $this->getEyePosition();
        $this->lastDeathPosition = new Vector3($position->getFloorX(), $position->getFloorY(), $position->getFloorZ());
        $this->lastDeathWorldName = $this->world->getFolderName();
        $this->lastDeathDimension = $this->world->getDimension();

        $this->leaveBed(false);
        $this->dismountVehicle();
        $this->deathCause = null;
        $this->dead = true;
        $this->setGliding(false);
        $this->updateCursorItemDrag(false);
        $this->effects->clear();

        $keep = $this->session->getServer()->isKeepInventory();
        $event = new PlayerDeathEvent($this, $source, new Translation($cause, $parameters), $keep ? [] : $this->getInventoryDrops(), $keep);
        $event->call();

        if(!$event->getKeepInventory()){
            $this->moveUIItemsToInventory();

            foreach([$this->inventory, $this->armorInventory, $this->offHandInventory] as $inventory){
                $inventory->clearAll();
            }

            ExperienceOrb::award($this->world, $this->position, min($this->xpLevel * 7, 100));
            $this->xpLevel = 0;
            $this->xpProgress = 0.0;
        }

        foreach($event->getDrops() as $item){
            $this->world->dropItem($this->position, $item);
        }

        foreach($this->viewers as $viewer){
            $viewer->getNetworkSession()->sendActorEvent($this, ActorEventPacket::DEATH);
        }

        $this->session->onDeath($cause, $parameters);
        $this->session->getServer()->onPlayerDeath($event, $cause, $parameters);
    }

    /**
     * Everything the player carries that drops when they die, curse of vanishing left out.
     *
     * @return list<Item>
     */
    private function getInventoryDrops() : array{
        $drops = [];

        foreach([$this->inventory, $this->armorInventory, $this->offHandInventory, $this->uiInventory] as $inventory){
            foreach($inventory->getContents() as $item){
                if(!$item->hasEnchantment(Enchantment::VANISHING)){
                    $drops[] = $item;
                }
            }
        }

        return $drops;
    }

    /**
     * @throws JsonException
     */
    public function tick(int $currentTick) : void{
        if(!$this->spawned || $this->dead){
            return;
        }

        $this->effects->tick();
        $this->tickInvulnerability();
        $this->tickFire();

        if($this->dead){
            return;
        }

        if(!$this->gameMode->isInvulnerable()){
            $this->tickHunger($this->session->getServer()->getDifficulty());
        }

        $this->recipeBook->tick($currentTick);
        $this->itemUser->tick();
        $this->updateShield();
        $this->tickElytra();

        if($this->sleepingAt !== null){
            ++$this->sleepTicks;
        }

        if(!$this->gameMode->isInvulnerable()){
            $this->tickVoidDamage($currentTick);
        }

        if($currentTick - $this->lastSuffocationTick >= self::SUFFOCATION_TICKS && $this->isHeadInBlock()){
            $this->lastSuffocationTick = $currentTick;
            $this->damage(new DamageSource(DamageSource::CAUSE_SUFFOCATION, self::SUFFOCATION_DAMAGE));
        }

        $this->tickBlockContact();
        $this->tickTurtleHelmet();
        $this->tickAir();
        $this->containerOpener->tick();
        $this->portalTravel->tick();
    }

    /**
     * Whether the player's eyes are inside a full block (spectators fly through blocks).
     */
    public function isHeadInBlock() : bool{
        if($this->sleepingAt !== null || !$this->gameMode->hasCollision()){
            return false;
        }

        $eyes = $this->isGliding() ? $this->position->add(0, 0.4, 0) : $this->getEyePosition();
        [$x, $y, $z] = [$eyes->getFloorX(), $eyes->getFloorY(), $eyes->getFloorZ()];

        return $y >= Chunk::MIN_Y && $y <= Chunk::MAX_Y && $this->world->isChunkLoaded($x >> 4, $z >> 4) && BlockCollision::isFullCube($this->world->getBlock($x, $y, $z));
    }

    private function tickBlockContact() : void{
        $moved = $this->movedSinceContact;
        $this->movedSinceContact = false;

        if(!$this->gameMode->hasCollision() || $this->gameMode->isInvulnerable()){
            return;
        }

        $half = $this->getWidth() / 2 - 0.001;
        [$minX, $minY, $minZ] = [$this->position->x - $half, $this->position->y + 0.001, $this->position->z - $half];
        [$maxX, $maxY, $maxZ] = [$this->position->x + $half, $this->position->y + $this->getHeight() - 0.001, $this->position->z + $half];
        $hurt = null;
        $burn = 0;
        $wet = false;

        for($x = (int) floor($minX); $x <= (int) floor($maxX); ++$x){
            for($z = (int) floor($minZ); $z <= (int) floor($maxZ); ++$z){
                $chunk = $this->world->getChunk($x >> 4, $z >> 4);

                if($chunk === null){
                    continue;
                }

                for($y = max(Chunk::MIN_Y, (int) floor($minY - 0.01)); $y <= min(Chunk::MAX_Y, (int) floor($maxY)); ++$y){
                    $block = $chunk->getBlock($x & 15, $y, $z & 15);

                    if($y + 1 <= $minY && $block->getName() !== BlockIds::CACTUS){
                        continue;
                    }

                    [$cause, $amount, $seconds] = match(true){
                        $block->getName() === BlockIds::CACTUS => [DamageSource::CAUSE_CONTACT, 1.0, 0],
                        $block->getName() === BlockIds::FIRE => [DamageSource::CAUSE_FIRE, 1.0, self::FIRE_SECONDS],
                        $block->getName() === BlockIds::SOUL_FIRE => [DamageSource::CAUSE_FIRE, 2.0, self::FIRE_SECONDS],
                        $block->getName() === BlockIds::LAVA, $block->getName() === BlockIds::FLOWING_LAVA => [DamageSource::CAUSE_LAVA, 4.0, self::LAVA_SECONDS],
                        $block->getName() === BlockIds::CAMPFIRE && $block->getProperty(BlockProperties::EXTINGUISHED) === false => [DamageSource::CAUSE_FIRE, 1.0, 0],
                        $block->getName() === BlockIds::SOUL_CAMPFIRE && $block->getProperty(BlockProperties::EXTINGUISHED) === false => [DamageSource::CAUSE_FIRE, 2.0, 0],
                        $block->getName() === BlockIds::CAULDRON && $block->getProperty(BlockProperties::FILL_LEVEL) > 0 => $block->getProperty(BlockProperties::CAULDRON_LIQUID) === "lava" ? [DamageSource::CAUSE_LAVA, 4.0, self::LAVA_SECONDS] : [null, -1.0, 0],
                        $block->getName() === BlockIds::POWDER_SNOW => [null, -1.0, 0],
                        $block->getName() === BlockIds::SWEET_BERRY_BUSH && $moved && $block->getProperty(BlockProperties::GROWTH) !== 0 => [DamageSource::CAUSE_SWEET_BERRY, 1.0, 0],
                        default => [null, 0.0, 0]
                    };

                    if($amount < 0){
                        $wet = true;
                    }elseif($cause !== null && ($hurt === null || $amount > $hurt->getAmount())){
                        $hurt = new DamageSource($cause, $amount);
                    }

                    $burn = max($burn, $seconds);
                }
            }
        }

        $below = $this->position->add(0, -0.2, 0);

        if($hurt === null && $this->onGround && !$this->sneaking && $this->armorInventory->getBoots()->getEnchantmentLevel(Enchantment::FROST_WALKER) === 0 && $below->getFloorY() >= Chunk::MIN_Y && $this->world->isChunkLoaded($below->getFloorX() >> 4, $below->getFloorZ() >> 4) && $this->world->getBlock($below->getFloorX(), $below->getFloorY(), $below->getFloorZ())->getName() === BlockIds::MAGMA){
            $hurt = new DamageSource(DamageSource::CAUSE_MAGMA, 1.0);
        }

        if($wet){
            $this->extinguish();
        }elseif($burn > 0){
            $this->setOnFire($burn);
        }

        if($hurt !== null){
            $this->damage($hurt);
        }
    }

    private function tickTurtleHelmet() : void{
        if($this->armorInventory->getHelmet()->getId() !== ItemIds::TURTLE_HELMET || $this->isHeadInWater()){
            return;
        }

        if(($this->effects->get(Effect::WATER_BREATHING)?->getRemaining() ?? 0) <= self::TURTLE_BREATHING_TICKS - 20){
            $this->effects->add(new EffectInstance(Effect::WATER_BREATHING, self::TURTLE_BREATHING_TICKS, 0, false, false));
        }
    }

    public function canBreatheUnderwater() : bool{
        if($this->gameMode->isInvulnerable() || parent::canBreatheUnderwater()){
            return true;
        }

        $eyes = $this->getEyePosition();
        $y = $eyes->getFloorY();

        return $y >= Chunk::MIN_Y && $y <= Chunk::MAX_Y && $this->world->getChunk($eyes->getFloorX() >> 4, $eyes->getFloorZ() >> 4)?->getBlock($eyes->getFloorX() & 15, $y, $eyes->getFloorZ() & 15)->getName() === BlockIds::BUBBLE_COLUMN;
    }

    protected function getRespirationLevel() : int{
        return $this->armorInventory->getHelmet()->getEnchantmentLevel(Enchantment::RESPIRATION);
    }

    protected function onAirChanged() : void{
        if($this->spawned){
            $this->session->sendOwnMetadata();
        }
    }

    public function isUsingItem() : bool{
        return $this->itemUser->isUsing();
    }

    /**
     * @internal
     */
    public function onUsingItemChanged() : void{
        if($this->spawned){
            $this->shield->update();
            $this->broadcastEffectVisuals();
        }
    }

    /**
     * @internal
     * @throws JsonException;
     *
     * @param bool $onGround the client stopped against something below it
     * @param bool $jumped   the client started a jump this tick
     */
    public function onClientMove(Vector3 $from, bool $onGround, bool $jumped, bool $hitWall = false) : void{
        $dx = $this->position->x - $from->x;
        $dy = $this->position->y - $from->y;
        $dz = $this->position->z - $from->z;
        $previousY = $this->clientMotionY;
        $impactMotion = $hitWall && $this->isGliding() ? new Vector3($this->clientMotionX, $previousY, $this->clientMotionZ) : null;
        $this->clientMotionX = $dx;
        $this->clientMotionY = $dy;
        $this->clientMotionZ = $dz;
        $horizontal = sqrt($dx * $dx + $dz * $dz);

        if($this->swimming || $this->isHeadInWater()){
            $this->exhaust(0.01 * sqrt($horizontal * $horizontal + $dy * $dy));
        }elseif($this->isInWater()){
            $this->exhaust(0.01 * $horizontal);
        }elseif($this->sprinting && $onGround){
            $this->exhaust(0.1 * $horizontal);
        }

        if($jumped){
            $this->exhaust($this->sprinting ? 0.2 : 0.05);
            new PlayerJumpEvent($this)->call();
        }

        if(abs($dx) >= 0.003 || abs($dz) >= 0.003){
            $this->movedSinceContact = true;
        }

        $this->onGround = $onGround;
        $this->updateFallDistance($dy, $onGround, $previousY);
        if($impactMotion !== null && $this->isAlive()){
            $this->applyGlideImpact($impactMotion);
        }

        if($onGround){
            $this->setGliding(false);
        }
        $this->itemUser->onRiptideMove($from);

        if($onGround && $this->gameMode->hasCollision()){
            BigDripleaf::onStandingAt($this->world, $this->position);
        }
    }

    public function isOnGround() : bool{
        return $this->onGround;
    }

    private function breakPainting(Painting $painting) : bool{
        $reach = ($this->gameMode === GameMode::CREATIVE ? self::CREATIVE_ATTACK_REACH : self::ATTACK_REACH) + self::REACH_LEEWAY;

        if($this->dead || $this->gameMode === GameMode::SPECTATOR || $painting->isClosed() || $painting->getWorld() !== $this->world || $painting->distanceFrom($this->getEyePosition()) > $reach){
            return false;
        }

        $this->swingAttack();
        $painting->destroy(!$this->gameMode->hasInstantBuild());
        return true;
    }

    private function hitVehicle(Vehicle $vehicle) : bool{
        $reach = ($this->gameMode === GameMode::CREATIVE ? self::CREATIVE_ATTACK_REACH : self::ATTACK_REACH) + self::REACH_LEEWAY;

        if($this->dead || !$this->gameMode->allowsInteraction() || $vehicle->isClosed() || $vehicle->getWorld() !== $this->world || $vehicle->distanceToBox($this->getEyePosition()) > $reach){
            return false;
        }

        $this->swingAttack();
        $vehicle->hurt(min(4.0, ToolInfo::getAttackDamage($this->inventory->getItemInHand()->getId())), $this);
        return true;
    }

    public function attackEntity(Entity $target) : bool{
        if($target instanceof Fireball || $target instanceof WindCharge){
            $reach = ($this->gameMode === GameMode::CREATIVE ? self::CREATIVE_ATTACK_REACH : self::ATTACK_REACH) + self::REACH_LEEWAY;

            if($this->dead || !$this->gameMode->allowsInteraction() || $target->isClosed() || $target->getWorld() !== $this->world ||
                $target->distanceToBox($this->getEyePosition()) > $reach || !$target->deflect($this)){
                return false;
            }

            $this->swingAttack();
            return true;
        }

        if($target instanceof Painting){
            return $this->breakPainting($target);
        }

        if($target instanceof LeashKnot){
            $reach = ($this->gameMode === GameMode::CREATIVE ? self::CREATIVE_ATTACK_REACH : self::ATTACK_REACH) + self::REACH_LEEWAY;

            if($this->dead || !$this->gameMode->allowsInteraction() || $target->isClosed() || $target->getWorld() !== $this->world ||
                $target->distanceToBox($this->getEyePosition()) > $reach){
                return false;
            }

            $this->swingAttack();
            $target->destroy();
            return true;
        }

        if($target instanceof Vehicle){
            return $this->hitVehicle($target);
        }

        if($this->dead || !$this->gameMode->allowsInteraction() || $target === $this || !$target instanceof Living || !$target->isAlive() || $target->isClosed() || $target->getWorld() !== $this->world){
            return false;
        }

        $reach = ($this->gameMode === GameMode::CREATIVE ? self::CREATIVE_ATTACK_REACH : self::ATTACK_REACH) + self::REACH_LEEWAY;

        if($target->distanceToBox($this->getEyePosition()) > $reach){
            return false;
        }

        if($target instanceof self && (!$this->session->getServer()->isPvpEnabled() || !$target->isSpawned())){
            return false;
        }

        $this->swingAttack();
        $this->exhaust(0.1);

        $held = $this->inventory->getItemInHand();
        $attackPosition = $this->position;
        $attackWorld = $this->world;
        $fallDistance = $this->fallDistance;
        $maceSmashDamage = $held->getId() === ItemIds::MACE && !$this->onGround ?
            ToolInfo::getMaceSmashDamage($fallDistance, $held->getEnchantmentLevel(Enchantment::DENSITY)) : null;
        $damage = $maceSmashDamage ?? ToolInfo::getAttackDamage($held->getId());
        $strength = $this->effects->getLevel(Effect::STRENGTH);
        $weakness = $this->effects->getLevel(Effect::WEAKNESS);

        if($maceSmashDamage !== null){
            for($level = 0; $level < $strength; ++$level){
                $damage = $damage * 1.3 + 1.0;
            }

            for($level = 0; $level < $weakness; ++$level){
                $damage = $damage * 0.8 - 0.5;
            }
        }else{
            $damage += 3.0 * $strength - 4.0 * $weakness;
        }

        $damage = max(0.0, $damage);
        $critical = $this->isCriticalHit();

        if($critical){
            $damage *= self::CRITICAL_MULTIPLIER;
        }

        $bonus = self::getEnchantmentDamage($held, $target);
        $damage += $bonus;
        $position = $target->getPosition();
        $groundedTarget = $maceSmashDamage !== null && ($target instanceof self ? $target->isOnGround() : $target->isOnGroundForMovement());

        $armorReductionPenalty = min(1.0, 0.15 * $held->getEnchantmentLevel(Enchantment::BREACH));
        $source = new DamageSource(DamageSource::CAUSE_ENTITY_ATTACK, $damage, $this, bypassesShield: $maceSmashDamage !== null, armorReductionPenalty: $armorReductionPenalty);

        if(!$target->damage($source)){
            if(!$source->wasBlocked()){
                $this->broadcastNear($target, LevelSoundEventPacket::create(LevelSoundEvent::ATTACK_NODAMAGE, $position->x, $position->y, $position->z));
            }

            return false;
        }

        if($target instanceof Mob && $source->getAmount() >= 18.0){
            $this->awardAchievement(Achievements::OVERKILL);
        }

        if($target->wasLastHitFresh()){
            $to = $target->getPosition();
            $x = $to->x - $this->position->x;
            $z = $to->z - $this->position->z;
            $knockbackLevel = $held->getEnchantmentLevel(Enchantment::KNOCKBACK);

            if($target instanceof Mob){
                $target->applyMeleeKnockback($x, $z, $this->sprinting, $knockbackLevel);
            }else{
                $extra = self::SPRINT_KNOCKBACK * ($knockbackLevel + ($this->sprinting ? 1 : 0));
                $target->knockBack($x, $z, extra: $extra, yaw: $this->yaw);
            }
        }

        if($maceSmashDamage !== null && $this->isAlive() && $this->world === $attackWorld && $this->position->equals($attackPosition) && $target->getWorld() === $attackWorld){
            $this->finishMaceSmash($target, $position, $groundedTarget, $fallDistance, $held->getEnchantmentLevel(Enchantment::WIND_BURST));
        }

        $fireAspect = $held->getEnchantmentLevel(Enchantment::FIRE_ASPECT);

        if($fireAspect > 0 && $target->isAlive()){
            $target->setOnFire(4 * $fireAspect);
        }

        $bane = $held->getEnchantmentLevel(Enchantment::BANE_OF_ARTHROPODS);

        if($bane > 0 && $target->isArthropod() && $target->isAlive()){
            $target->getEffects()->add(new EffectInstance(Effect::SLOWNESS, 20 + mt_rand(0, 10 * $bane), 3));
        }

        $attackSound = $maceSmashDamage !== null && $critical ? LevelSoundEvent::ATTACK_CRITICAL : LevelSoundEvent::ATTACK_STRONG;
        $this->broadcastNear($target, LevelSoundEventPacket::create($attackSound, $position->x, $position->y, $position->z));

        if($critical){
            $this->broadcastNear($target, AnimatePacket::create(AnimatePacket::ACTION_CRITICAL_HIT, $target->getId(), data: 55.0));
        }

        if($bonus > 0){
            $this->broadcastNear($target, AnimatePacket::create(AnimatePacket::ACTION_MAGIC_CRITICAL_HIT, $target->getId(), data: 15.0));
        }

        if(!$this->gameMode->hasInstantBuild()){
            $this->wearHeld(ToolInfo::getAttackWear($held->getId()));
        }

        return true;
    }

    private function finishMaceSmash(Living $target, Vector3 $impact, bool $groundedTarget, float $fallDistance, int $windBurstLevel) : void{
        $this->fallDistance = 0.0;
        $center = $this->position;
        $world = $this->world;
        $level = min(3, $windBurstLevel);
        $boost = match($level){
            1 => 1.10,
            2 => 1.63,
            3 => 2.06,
            default => 0.0
        };
        $this->setMotion(new Vector3($this->clientMotionX, $boost * (1.0 - min(1.0, $this->getKnockbackResistance())), $this->clientMotionZ));

        if($level > 0){
            $this->windChargeFallOrigin = null;
            $this->getMovementCheck()->onAirborneLaunch(7.1 * $level);
        }

        if($groundedTarget){
            $this->broadcastNear($target, LevelEventPacket::create(LevelEvent::PARTICLE_SMASH_ATTACK_GROUND_DUST, $impact->x, $impact->y, $impact->z));
        }

        $sound = match(true){
            !$groundedTarget => LevelSoundEvent::MACE_SMASH_AIR,
            $fallDistance > 5.0 => LevelSoundEvent::MACE_HEAVY_SMASH_GROUND,
            default => LevelSoundEvent::MACE_SMASH_GROUND
        };
        $this->broadcastNear($target, LevelSoundEventPacket::create($sound, $center->x, $center->y + $this->getEyeHeight(), $center->z));

        $pushPlayers = $this->getServer()->isPvpEnabled() && $world->getGameRules()->getBool(GameRules::PVP);

        foreach($world->getEntities() as $entity){
            if(!$entity instanceof Living || $entity === $this || $entity === $target || !$entity->isAlive() || $entity->isClosed() ||
                ($entity instanceof self && (!$pushPlayers || !$entity->isSpawned() || $entity->isFlying() || !$entity->getGameMode()->allowsInteraction()))){
                continue;
            }

            $position = $entity->getPosition();
            $distanceSquared = $position->distanceSquared($impact);

            if($distanceSquared >= 9.0){
                continue;
            }

            $resistance = 1.0 - min(1.0, $entity->getKnockbackResistance());
            $motion = $entity->getMotion();
            $x = $position->x - $impact->x;
            $z = $position->z - $impact->z;
            $horizontal = sqrt($x * $x + $z * $z);
            $scale = $horizontal > 0.0 ? (1.0 - sqrt($distanceSquared) / 3.0) * 0.9 * $resistance / $horizontal : 0.0;
            $entity->setMotion(new Vector3($motion->x + $x * $scale, max($motion->y, 0.6 * $resistance), $motion->z + $z * $scale));
        }

        if($level > 0){
            Explosion::fromMace($this, $center, $level)->explode();
        }
    }

    /**
     * What the weapon's enchantments add against $target: sharpness against anything, smite
     * against the undead, bane of arthropods against spiders and their kind.
     */
    public static function getEnchantmentDamage(Item $weapon, Living $target) : float{
        $bonus = self::SHARPNESS_DAMAGE * $weapon->getEnchantmentLevel(Enchantment::SHARPNESS);

        if($target->isUndead()){
            $bonus += self::SMITE_DAMAGE * $weapon->getEnchantmentLevel(Enchantment::SMITE);
        }

        if($target->isArthropod()){
            $bonus += self::SMITE_DAMAGE * $weapon->getEnchantmentLevel(Enchantment::BANE_OF_ARTHROPODS);
        }

        return $bonus + ThrownTrident::getImpalingDamage($weapon, $target);
    }

    protected function getArmorValues() : array{
        $defense = 0;
        $toughness = 0.0;

        foreach($this->armorInventory->getContents() as $item){
            $defense += ArmorInfo::getDefense($item->getId());
            $toughness += ArmorInfo::getToughness($item->getId());
        }

        return [$defense, $toughness];
    }

    protected function getProtectionPoints(DamageSource $source) : int{
        $points = 0;

        foreach($this->armorInventory->getContents() as $item){
            if($source->getCause() !== DamageSource::CAUSE_STARVATION){
                $points += $item->getEnchantmentLevel(Enchantment::PROTECTION);
            }

            $points += match(true){
                $source->isFire() => 2 * $item->getEnchantmentLevel(Enchantment::FIRE_PROTECTION),
                $source->getCause() === DamageSource::CAUSE_BLOCK_EXPLOSION, $source->getCause() === DamageSource::CAUSE_ENTITY_EXPLOSION => 2 * $item->getEnchantmentLevel(Enchantment::BLAST_PROTECTION),
                $source->getCause() === DamageSource::CAUSE_PROJECTILE => 2 * $item->getEnchantmentLevel(Enchantment::PROJECTILE_PROTECTION),
                $source->getCause() === DamageSource::CAUSE_FALL => 3 * $item->getEnchantmentLevel(Enchantment::FEATHER_FALLING),
                default => 0
            };
        }

        return $points;
    }

    public function getKnockbackResistance() : float{
        $resistance = 0.0;

        foreach($this->armorInventory->getContents() as $item){
            $resistance += ArmorInfo::getKnockbackResistance($item->getId());
        }

        return $resistance;
    }

    /**
     * Armor that stopped some of the hit wears by a quarter of it, at least 1; thorns may hit
     * the attacker back.
     */
    protected function onHurt(DamageSource $source) : void{
        $anvil = $source->getCause() === DamageSource::CAUSE_FALLING_BLOCK;

        if((!$source->isReducedByArmor() && !$anvil) || $this->gameMode->hasInstantBuild()){
            return;
        }

        $attacker = $source->getAttacker();
        $hitsBack = $attacker instanceof Living && $attacker !== $this && $source->getCause() !== DamageSource::CAUSE_THORNS && ($source->getCause() === DamageSource::CAUSE_ENTITY_ATTACK || $source->getCause() === DamageSource::CAUSE_PROJECTILE);
        $wear = max(1, (int) floor($source->getAmount() / 4));

        foreach($this->armorInventory->getContents() as $slot => $item){
            if(ArmorInfo::getDefense($item->getId()) <= 0){
                continue;
            }

            $thorns = $hitsBack ? $item->getEnchantmentLevel(Enchantment::THORNS) : 0;
            $pieceWear = $wear;

            if($thorns > 0 && mt_rand(0, 99) < 15 * $thorns){
                $attacker->damage(new DamageSource(DamageSource::CAUSE_THORNS, $thorns > 10 ? $thorns - 10 : mt_rand(1, 4), $this));
                $pieceWear += 2;
            }

            $impact = $anvil && $slot === ArmorInventory::SLOT_HEAD ? (int) floor($source->getAmount() * (4 + 2 * mt_rand() / mt_getrandmax())) : 0;
            $this->applyArmorWear($slot, $item, $pieceWear, $impact);
        }
    }

    public function wearArmor(int $slot, int $amount) : bool{
        return $this->applyArmorWear($slot, $this->armorInventory->getItem($slot), $amount, 0);
    }

    private function applyArmorWear(int $slot, Item $item, int $amount, int $impact) : bool{
        if(!$item->equals($this->armorInventory->getItem($slot))){
            return false;
        }

        $worn = $impact > 0 ? $this->wearItem($item, $impact) : $item;
        $worn = $this->wearItem($worn, $amount);

        if($worn === $item){
            return false;
        }

        if($this->spawned){
            $damage = ($worn->isNull() ? $item->getMaxDurability() + 1 : $worn->getDamage()) - $item->getDamage();
            $this->session->sendDataPacket(new PlayerArmorDamagePacket([$slot => min(0x7fff, $damage)]));
        }

        $this->armorInventory->setItem($slot, $worn);
        return true;
    }

    protected function onFireChanged() : void{
        if($this->spawned){
            $this->broadcastEffectVisuals();
        }
    }

    /**
     * Falling, not standing, swimming, flying or blind: the next hit is a critical one.
     */
    public function isCriticalHit() : bool{
        return !$this->onGround && $this->fallDistance > 0 && !$this->flying && !$this->isInWater() && !$this->effects->has(Effect::BLINDNESS);
    }

    /**
     * The player's own client moves the player, so a push has to go to it.
     */
    public function setMotion(Vector3 $motion) : void{
        parent::setMotion($motion);
        $this->clientMotionX = $motion->x;
        $this->clientMotionY = $motion->y;
        $this->clientMotionZ = $motion->z;
        $this->getMovementCheck()->onPushed($motion);

        if($this->spawned){
            $this->session->sendDataPacket(SetActorMotionPacket::create($this->id, $motion->x, $motion->y, $motion->z, $this->session->getLastInputTick()));
        }
    }

    /**
     * @internal
     */
    public function applyWindChargeMotion(Vector3 $motion) : void{
        $this->windChargeFallOrigin = $this->position->y;
        $this->windChargeTick = $this->world->getCurrentTick();
        $this->setMotion($motion);
    }

    public function isGliding() : bool{
        return $this->gliding && $this->canGlide();
    }

    /**
     * @internal
     */
    public function canGlide() : bool{
        if(!$this->spawned || $this->dead || $this->isClosed() || !$this->gameMode->allowsInteraction() ||
            $this->flying || $this->swimming || $this->vehicle !== null || $this->sleepingAt !== null){
            return false;
        }

        $elytra = $this->armorInventory->getChestplate();

        return $elytra->getId() === ItemIds::ELYTRA && $elytra->getDamage() < $elytra->getMaxDurability() - 1 &&
            !$this->isInWater() && !$this->isCaughtByBlock();
    }

    /**
     * @internal
     */
    public function setGliding(bool $gliding) : void{
        $gliding = $gliding && $this->canGlide();
        if($gliding === $this->gliding){
            return;
        }

        $this->gliding = $gliding;
        $this->glideTicks = 0;
        $this->broadcastEffectVisuals();
        new PlayerToggleGlideEvent($this, $gliding)->call();
    }

    public function getHeight() : float{
        return $this->isGliding() ? self::GLIDE_HEIGHT : parent::getHeight();
    }

    private function tickElytra() : void{
        if(!$this->gliding){
            return;
        }

        if($this->onGround || !$this->canGlide()){
            $this->setGliding(false);
            return;
        }

        if(++$this->glideTicks < 20){
            return;
        }

        $this->glideTicks = 0;
        if(!$this->gameMode->hasInstantBuild() && $this->wearArmor(ArmorInventory::SLOT_CHEST, 1) && !$this->canGlide()){
            $this->setGliding(false);
        }
    }

    private function applyGlideImpact(Vector3 $motion) : void{
        $pitch = deg2rad($this->pitch);
        $yaw = deg2rad($this->yaw);
        $cosPitch = cos($pitch);
        $horizontal = sqrt($motion->x * $motion->x + $motion->z * $motion->z);
        // Predict the horizontal glide velocity immediately before it meets the wall.
        $lift = min(0.0, $motion->y - 0.08 + 0.06 * $cosPitch * $cosPitch) * -0.1 * $cosPitch * $cosPitch;
        $pullUp = $pitch < 0 ? -sin($pitch) * $horizontal * 0.04 : 0.0;
        $forward = 0.9 * ($lift - $pullUp) + 0.1 * $horizontal;
        $x = (0.9 * $motion->x - sin($yaw) * $forward) * 0.99;
        $z = (0.9 * $motion->z + cos($yaw) * $forward) * 0.99;

        // The client can still move partway to the wall before that velocity component is clipped.
        $movement = $this->getMovementCheck();
        $hitX = abs($x) > 0.001 && $movement->touchesGlideWall($this->position, $x > 0.0 ? 0.15 : -0.15, 0.0);
        $hitZ = abs($z) > 0.001 && $movement->touchesGlideWall($this->position, 0.0, $z > 0.0 ? 0.15 : -0.15);
        $remainingX = $hitX ? 0.0 : $x;
        $remainingZ = $hitZ ? 0.0 : $z;
        $damage = (sqrt($x * $x + $z * $z) - sqrt($remainingX * $remainingX + $remainingZ * $remainingZ)) * 10.0 - 3.0;
        $this->clientMotionX = $hitX ? 0.0 : $this->clientMotionX;
        $this->clientMotionZ = $hitZ ? 0.0 : $this->clientMotionZ;

        if($damage > 0.0){
            $this->damage(new DamageSource(DamageSource::CAUSE_FLY_INTO_WALL, $damage));
        }
    }

    public function isMovementRewindEnabled() : bool{
        return $this->session->isMovementRewindEnabled();
    }

    public function sendMovementCorrection(?Vector3 $velocity = null) : bool{
        return $this->session->sendMovementCorrection($velocity ?? Vector3::zero());
    }

    public function sendMovementEffect(MovementEffectType $effect, int $duration) : void{
        if($duration < 0 || $duration > 0x7fffffff){
            throw new InvalidArgumentException("Movement effect duration is outside the range for ticks");
        }

        if($this->spawned){
            $this->session->sendDataPacket(new MovementEffectPacket($this->id, $effect, $duration, $this->session->getLastInputTick()));
        }
    }

    /**
     * Sends $packet to everyone who sees $entity, the player and $entity included.
     */
    private function broadcastNear(Entity $entity, Packet $packet) : void{
        $targets = $entity->getViewers();
        $targets[$this->id] = $this;

        if($entity instanceof self){
            $targets[$entity->getId()] = $entity;
        }

        foreach($targets as $player){
            $player->getNetworkSession()->sendDataPacket($packet);
        }
    }

    /**
     * Wears the held item down by $amount uses, unbreaking can save it.
     */
    public function wearHeld(int $amount) : void{
        $item = $this->inventory->getItemInHand();
        $worn = $this->wearItem($item, $amount);

        if($worn !== $item){
            $this->inventory->setItemInHand($worn);
        }elseif($amount > 0 && $item->hasDurability()){
            $this->session->resendHeldItem();
        }
    }

    public function wearItem(Item $item, int $amount) : Item{
        $worn = Durability::wear($item, $amount);

        if($worn !== $item && $worn->isNull()){
            $this->session->sendDataPacket(LevelSoundEventPacket::create(LevelSoundEvent::BREAK, $this->position->x, $this->position->y, $this->position->z));
        }

        return $worn;
    }

    private function updateFallDistance(float $dy, bool $onGround, float $previousY) : void{
        if($this->flying || $this->swimming || $this->isInWater() || $this->effects->has(Effect::SLOW_FALLING) || $this->effects->has(Effect::LEVITATION)){
            $this->fallDistance = 0.0;
            $this->windChargeFallOrigin = null;
            return;
        }

        if($this->isCaughtByBlock()){
            $this->fallDistance = 0.0;
            $this->windChargeFallOrigin = null;
            return;
        }

        if($this->isGliding() && $previousY > -0.5){
            $this->fallDistance = 1.0;
        }

        if($onGround){
            $this->fallDistance -= min($dy, 0.0);
            $fall = $this->fallDistance;
            $this->fallDistance = 0.0;

            $below = $this->position->add(0, -0.2, 0);
            $landedOn = $below->getFloorY() >= Chunk::MIN_Y && $this->world->isChunkLoaded($below->getFloorX() >> 4, $below->getFloorZ() >> 4) ? $this->world->getBlock($below->getFloorX(), $below->getFloorY(), $below->getFloorZ())->getName() : BlockIds::AIR;
            $bounces = $landedOn === BlockIds::SLIME && !$this->sneaking;

            if($landedOn === BlockIds::FARMLAND){
                Farmland::trample($this->world, $below->getFloorX(), $below->getFloorY(), $below->getFloorZ(), $this, $fall);
            }

            if($bounces){
                $this->movementCheck?->onBounce($fall);
            }elseif($landedOn === BlockIds::BED){
                $this->movementCheck?->onBounce($fall * 0.5);
            }

            $tip = $landedOn === BlockIds::POINTED_DRIPSTONE ? $this->world->getBlock($below->getFloorX(), $below->getFloorY(), $below->getFloorZ()) : null;
            $stalagmite = $tip !== null && !PointedDripstone::isHanging($tip) && $tip->getProperty(BlockProperties::DRIPSTONE_THICKNESS) === PointedDripstone::TIP;

            $multiplier = match(true){
                $bounces => 0.0,
                $stalagmite => 2.0,
                $landedOn === BlockIds::HONEY_BLOCK, $landedOn === BlockIds::HAY_BLOCK => 0.2,
                $landedOn === BlockIds::BED => 0.5,
                default => 1.0
            };

            $damageFall = $fall;

            if($this->windChargeFallOrigin !== null && ($fall > 0.0 || $this->world->getCurrentTick() - $this->windChargeTick > 8)){
                $damageFall = min($fall, max(0.0, $this->windChargeFallOrigin - $this->position->y));
                $this->windChargeFallOrigin = null;
            }

            $damage = ($damageFall + ($stalagmite ? 2.5 : 0.0) - self::SAFE_FALL_DISTANCE - $this->effects->getLevel(Effect::JUMP_BOOST)) * $multiplier;

            if($damage >= 0.5 && $this->world->getGameRules()->getBool(GameRules::FALL_DAMAGE)){
                $this->damage(new DamageSource($stalagmite ? DamageSource::CAUSE_STALAGMITE : DamageSource::CAUSE_FALL, ceil($damage)));
            }
        }elseif($dy < 0){
            $this->fallDistance -= $dy;
        }else{
            $this->fallDistance = 0.0;
        }
    }

    /**
     * Whether the player climbs something or is stuck in a cobweb, a sweet berry bush or powder snow.
     */
    public function isCaughtByBlock() : bool{
        $x = $this->position->getFloorX();
        $z = $this->position->getFloorZ();

        if(!$this->world->isChunkLoaded($x >> 4, $z >> 4)){
            return false;
        }

        return array_any([$this->position->getFloorY(), (int) floor($this->position->y + 1.0)],
            fn(int $y) : bool => $y >= Chunk::MIN_Y && $y <= Chunk::MAX_Y && isset(self::BREAKS_FALL[$this->world->getBlock($x, $y, $z)->getName()]));
    }

    /**
     * Water at the feet or the head breaks a fall.
     */
    public function isInWater() : bool{
        return $this->isWaterAt($this->position->getFloorX(), $this->position->getFloorY(), $this->position->getFloorZ()) || $this->isHeadInWater();
    }

    public function isHeadInWater() : bool{
        $eyes = $this->getEyePosition();

        return $this->isWaterAt($eyes->getFloorX(), $eyes->getFloorY(), $eyes->getFloorZ());
    }

    /**
     * Water, or a block standing in water like kelp or a waterlogged slab.
     */
    private function isWaterAt(int $x, int $y, int $z) : bool{
        $chunk = $this->world->getChunk($x >> 4, $z >> 4);

        if($chunk === null || $y < Chunk::MIN_Y || $y > Chunk::MAX_Y){
            return false;
        }

        foreach([0, 1] as $layer){
            $name = $chunk->getBlock($x & 15, $y, $z & 15, $layer)->getName();

            if($name === BlockIds::WATER || $name === BlockIds::FLOWING_WATER || $name === BlockIds::BUBBLE_COLUMN || $name === BlockIds::KELP || $name === BlockIds::SEAGRASS){
                return true;
            }
        }

        return false;
    }

    public function isMovementDebugEnabled() : bool{
        return $this->movementDebugEnabled;
    }

    public function setMovementDebugEnabled(bool $enabled) : void{
        $this->movementDebugEnabled = $enabled;
    }

    public function isSprinting() : bool{
        return $this->sprinting;
    }

    /**
     * @internal
     */
    public function setSprinting(bool $sprinting) : void{
        if($sprinting !== $this->sprinting){
            $this->sprinting = $sprinting;
            new PlayerToggleSprintEvent($this, $sprinting)->call();
        }
    }

    public function isSneaking() : bool{
        return $this->sneaking;
    }

    /**
     * @internal
     */
    public function setSneaking(bool $sneaking) : void{
        if($sneaking !== $this->sneaking){
            $this->sneaking = $sneaking;
            new PlayerToggleSneakEvent($this, $sneaking)->call();
            $this->updateShield();
        }
    }

    public function isBlocking() : bool{
        return $this->shield->isRaised();
    }

    /**
     * @internal
     */
    public function isShieldTransitioning() : bool{
        return $this->shield->isTransitioning();
    }

    /**
     * @internal
     */
    public function tryBlockDamage(DamageSource $source) : bool{
        if(!$this->shield->block($source)){
            return false;
        }

        $this->updateShield();
        return true;
    }

    private function updateShield() : void{
        if($this->shield->update()){
            $this->broadcastEffectVisuals();
        }
    }

    public function getInteractText() : string{
        return $this->interactText;
    }

    /**
     * @internal
     */
    public function setInteractText(string $text) : void{
        if($this->interactText !== $text){
            $this->interactText = $text;
            $this->session->sendOwnMetadata();
        }
    }

    public function isSwimming() : bool{
        return $this->swimming;
    }

    /**
     * @internal
     */
    public function setSwimming(bool $swimming) : void{
        if($swimming !== $this->swimming){
            $this->swimming = $swimming;
            new PlayerToggleSwimEvent($this, $swimming)->call();
        }
    }

    public function getFallDistance() : float{
        return $this->fallDistance;
    }

    public function respawn() : void{
        if(!$this->dead){
            return;
        }

        $this->dead = false;
        $this->fireTicks = 0;
        $this->resetVitals();
        $this->flying = $this->gameMode->forcesFlying();
        $this->swimming = false;
        $this->sprinting = false;
        $this->lastDamageSource = null;

        [$world, $position] = $this->getSpawnLocation();

        if($this->spawnAtBed && $this->spawnPosition !== null){
            $standUp = Beds::findStandUpSpot($world, $this->spawnPosition->getFloorX(), $this->spawnPosition->getFloorY(), $this->spawnPosition->getFloorZ());

            if($standUp === null){
                $this->setSpawnPosition(null);
                $this->sendTranslation("%tile.bed.notValid");
                [$world, $position] = $this->getSpawnLocation();
            }else{
                $position = $standUp;
            }
        }

        $event = new PlayerRespawnEvent($this, $world, $position);
        $event->call();

        $this->despawnFromAll();
        $this->doTeleport($event->getPosition(), null, null, $event->getWorld());

        $this->session->onRespawn();
        $this->updateVisibility();
    }

    private function resetVitals() : void{
        $this->health = $this->maxHealth;
        $this->absorption = 0.0;
        $this->food = self::MAX_FOOD;
        $this->saturation = self::DEFAULT_SATURATION;
        $this->exhaustion = 0.0;
        $this->foodTickTimer = 1;
        $this->air = self::MAX_AIR;
        $this->breathing = true;
        $this->fallDistance = 0.0;
    }

    public function updateVisibility() : void{
        foreach($this->session->getServer()->getInGamePlayers() as $other){
            if($other === $this || $other->getWorld() !== $this->world){
                continue;
            }

            if($this->isVisibleTo($other)){
                $this->spawnTo($other);
            }else{
                $this->despawnFrom($other);
            }

            if($other->isVisibleTo($this)){
                $other->spawnTo($this);
            }else{
                $other->despawnFrom($this);
            }
        }
    }

    protected function onAttributesChanged() : void{
        if($this->spawned){
            $this->session->sendAttributes();
        }
    }

    /**
     * True once the client has finished loading and is in the world.
     */
    public function isSpawned() : bool{
        return $this->spawned;
    }

    /**
     * @internal
     */
    public function onSpawned() : void{
        $this->spawned = true;
        $this->resendClientControls();

        if($this->inventoryOptions !== null){
            $this->session->sendDataPacket(SetPlayerInventoryOptionsPacket::create($this->inventoryOptions));
        }

        foreach($this->furnaceOptions as $type => $options){
            $this->session->sendDataPacket(SetPlayerFurnaceOptionsPacket::create($type, $options));
        }

        foreach($this->effects->all() as $effect){
            $this->session->sendEffect(MobEffectPacket::EVENT_ADD, $effect);
        }

        if($this->effects->all() !== []){
            $this->session->sendOwnMetadata();
        }
    }

    public function isOnline() : bool{
        return !$this->closed && $this->isConnected();
    }

    public function isConnected() : bool{
        return $this->session->isConnected();
    }

    /**
     * Disconnects the player and shows $reason on their screen. False when a plugin stopped it.
     */
    public function transfer(string $address, int $port = 19132, ?string $message = null) : bool{
        if(!$this->session->isConnected()){
            return false;
        }

        $event = new PlayerTransferEvent($this, $address, $port, $message ?? "Transferred to another server");
        $event->call();

        return !$event->isCancelled() && $this->session->transfer($event->getAddress(), $event->getPort(), $event->getMessage());
    }

    /**
     * Updates the native matchmaking status for this player.
     */
    public function setMatchmakingState(MatchmakingState $state, string $destinationName = "", ?MatchmakingStateOptions $options = null) : bool{
        if($this->session->getState() !== NetworkSession::STATE_IN_GAME || $this->closed){
            return false;
        }

        $this->matchmakingState = new ClientboundMatchmakingStatePacket($state, $destinationName, $options);
        $this->session->sendDataPacket($this->matchmakingState);
        return true;
    }

    public function getPartyInfo() : ?PlayerPartyInfo{
        return $this->partyInfo;
    }

    /**
     * @internal
     */
    public function updatePartyInfo(?PlayerPartyInfo $party) : void{
        $previous = $this->partyInfo;

        if($previous?->id === $party?->id && $previous?->leader === $party?->leader){
            return;
        }

        if($previous?->id !== $party?->id){
            $this->pendingPartyDestination = null;
        }

        $this->partyInfo = $party;
        (new PlayerPartyChangeEvent($this, $previous, $party))->call();
    }

    public function sendPartyDestinationCookie(string $cookie, PartyDestinationCookieIntent $intent, string $destinationName) : bool{
        if($this->closed || $this->session->getState() !== NetworkSession::STATE_IN_GAME){
            return false;
        }

        if($cookie === ""){
            throw new InvalidArgumentException("Party destination cookie cannot be empty");
        }

        $packet = new SendPartyDestinationCookiePacket($cookie, $intent, $destinationName);
        $this->pendingPartyDestination = $packet;
        $this->partyDestinationExpiresAt = $this->getServer()->getCurrentTick() + 600;
        $this->session->sendDataPacket($packet);
        return true;
    }

    /**
     * @internal
     */
    public function handlePartyDestinationResponse(string $cookie, bool $accepted) : void{
        $request = $this->pendingPartyDestination;

        if($request === null){
            return;
        }

        if($this->getServer()->getCurrentTick() >= $this->partyDestinationExpiresAt){
            $this->pendingPartyDestination = null;
            return;
        }

        if($request->cookie === $cookie){
            $this->pendingPartyDestination = null;
            (new PlayerPartyDestinationResponseEvent($this, $request, $accepted))->call();
        }
    }

    public function getMatchmakingState() : MatchmakingState{
        return $this->matchmakingState?->state ?? MatchmakingState::IDLE;
    }

    public function getMatchmakingDestination() : ?string{
        return $this->matchmakingState?->destinationName;
    }

    /**
     * @internal
     */
    public function handleMatchmakingCancel() : void{
        $current = $this->matchmakingState;

        if($current === null || ($current->state !== MatchmakingState::MATCHMAKING && $current->state !== MatchmakingState::REQUEUE_AS_PARTY)){
            return;
        }

        $event = new PlayerMatchmakingCancelEvent($this, $current->destinationName);
        $event->call();

        if(!$event->isCancelled() && $this->matchmakingState === $current){
            $this->setMatchmakingState(MatchmakingState::CANCELED, $current->destinationName, new MatchmakingStateOptions(triggeredByLocalPlayer: true));
        }
    }

    public function kick(string $reason) : bool{
        $event = new PlayerKickEvent($this, $reason);
        $event->call();

        if($event->isCancelled()){
            return false;
        }

        $this->session->disconnect($event->getReason());
        return true;
    }

    /**
     * Shows a plain message in the player's chat.
     */
    public function sendMessage(string $message) : void{
        $this->session->sendMessage($message);
    }

    /**
     * @param list<string> $parameters
     */
    public function sendTranslation(string $message, array $parameters = []) : void{
        $this->session->sendTranslation($message, $parameters);
    }

    public function sendCommandFeedback(CommandFeedback $feedback) : void{
        $this->session->sendCommandFeedback($feedback);
    }

    /**
     * Text above the hotbar, shown for a few seconds.
     */
    public function sendPopup(string $message) : void{
        $this->sendText(TextPacket::popup($message));
    }

    /**
     * Text in the middle of the screen, above the popup.
     */
    public function sendTip(string $message) : void{
        $this->sendText(TextPacket::tip($message));
    }

    /**
     * @param list<string> $parameters
     */
    public function sendJukeboxPopup(string $message, array $parameters = []) : void{
        $this->sendText(TextPacket::jukeboxPopup($message, $parameters));
    }

    /**
     * A chat message that still shows when the player has chat turned off.
     */
    public function sendSystemMessage(string $message) : void{
        $this->sendText(TextPacket::system($message));
    }

    /**
     * Shown as "<from> whispers to you: message".
     */
    public function sendWhisper(string $from, string $message) : void{
        $this->sendText(TextPacket::whisper($from, $message));
    }

    /**
     * Shown as "[from] message", like /say.
     */
    public function sendAnnouncement(string $from, string $message) : void{
        $this->sendText(TextPacket::announcement($from, $message));
    }

    /**
     * Shows a big title, with an optional subtitle under it. Times are in ticks (20 = 1 second);
     * leave them at -1 to keep the current ones (the client default is 10, 70, 20).
     */
    public function sendTitle(string $title, string $subtitle = "", int $fadeIn = -1, int $stay = -1, int $fadeOut = -1) : void{
        if($fadeIn >= 0 && $stay >= 0 && $fadeOut >= 0){
            $this->setTitleDuration($fadeIn, $stay, $fadeOut);
        }

        if($subtitle !== ""){
            $this->sendSubTitle($subtitle);
        }

        $this->session->sendDataPacket(SetTitlePacket::title($title));
    }

    /**
     * Sets the subtitle for the next title, or changes it while a title is showing.
     */
    public function sendSubTitle(string $subtitle) : void{
        $this->session->sendDataPacket(SetTitlePacket::subtitle($subtitle));
    }

    /**
     * Text above the hotbar, in the same place as a popup.
     */
    public function sendActionBarMessage(string $message) : void{
        $this->session->sendDataPacket(SetTitlePacket::actionBar($message));
    }

    /**
     * Times are in ticks (20 = 1 second).
     */
    public function setTitleDuration(int $fadeIn, int $stay, int $fadeOut) : void{
        $this->session->sendDataPacket(SetTitlePacket::durations($fadeIn, $stay, $fadeOut));
    }

    /**
     * Removes the title and subtitle from the screen.
     */
    public function removeTitles() : void{
        $this->session->sendDataPacket(SetTitlePacket::clear());
    }

    /**
     * Removes the title and puts the durations back to the client's defaults.
     */
    public function resetTitles() : void{
        $this->session->sendDataPacket(SetTitlePacket::reset());
    }

    /**
     * Slides a notification in at the top of the screen, like an achievement.
     */
    public function sendToast(string $title, string $body) : void{
        $this->session->sendDataPacket(ToastRequestPacket::create($title, $body));
    }

    /**
     * Plays an emote for this player and nearby players who can see them.
     */
    public function playEmote(string $id, int $lengthTicks = 0, bool $muteChat = false, bool $includeSelf = true) : bool{
        if(!$this->spawned || !$this->isOnline() || $this->dead || $this->gameMode === GameMode::SPECTATOR || $lengthTicks < 0 || $lengthTicks > 0xffffffff){
            return false;
        }

        try{
            $id = UUID::fromString($id)->toString();
        }catch(InvalidArgumentException){
            return false;
        }

        $event = new PlayerEmoteEvent($this, $id);
        $event->call();

        if($event->isCancelled()){
            return false;
        }

        $flags = EmotePacket::SERVER_SIDE | ($muteChat ? EmotePacket::MUTE_CHAT : 0);
        $packet = EmotePacket::create($this->id, $id, $lengthTicks, $this->getXuid(), $flags);

        foreach($this->getViewers() as $viewer){
            $viewer->getNetworkSession()->sendDataPacket($packet);
        }

        if($includeSelf){
            $this->session->sendDataPacket($packet);
        }
        return true;
    }

    /**
     * @return list<UUID>
     */
    public function getEquippedEmotes() : array{
        return $this->equippedEmotes;
    }

    /**
     * @internal
     *
     * @param list<UUID> $emoteIds
     */
    public function updateEquippedEmotes(array $emoteIds) : void{
        if($this->equippedEmotes == $emoteIds){
            return;
        }

        $this->equippedEmotes = $emoteIds;
        $packet = EmoteListPacket::create($this->id, $emoteIds);

        foreach($this->getViewers() as $viewer){
            $viewer->getNetworkSession()->sendDataPacket($packet);
        }
    }

    public function getScoreboard() : Scoreboard{
        return $this->scoreboard;
    }

    /**
     * Sends viewer-only block states. Layer 0 is the primary block and layer 1 is its secondary liquid layer.
     *
     * @param list<array{int, int, int, BlockState}> $changes
     */
    public function sendBlockChanges(array $changes, int $layer = 0) : void{
        if($layer !== 0 && $layer !== 1){
            throw new InvalidArgumentException("Block layer must be 0 or 1");
        }

        $translator = $this->getServer()->getBlockTranslator();
        $packets = [];

        foreach($changes as [$x, $y, $z, $block]){
            $packet = UpdateBlockPacket::create($x, $y, $z, $translator->getNetworkId($block));
            $packet->layer = $layer;
            $packets[] = $packet;
        }

        $this->session->sendDataPackets($packets);
    }

    public function getLocatorBar() : LocatorBar{
        return $this->locatorBar;
    }

    public function getBossBar() : BossBar{
        return $this->bossBar;
    }

    /**
     * Shows a form to this player. The callback receives the player, answer and optional cancellation reason.
     *
     * @param Closure(Player, array|bool|int|null, ?int) : void $onResponse
     */
    public function sendForm(Form $form, Closure $onResponse) : int{
        return $this->forms->send($form, $onResponse);
    }

    /**
     * Queues a screen defined on the client and returns its session form ID.
     */
    public function showDataDrivenScreen(string $screenId, ?int $dataInstanceId = null) : ?int{
        return $this->forms->showDataDrivenScreen($screenId, $dataInstanceId);
    }

    public function showDataDrivenForm(DataDrivenForm $form) : ?int{
        return $this->forms->showDataDrivenForm($form);
    }

    public function getDataDrivenFormValue(int $formId, string $key) : float|bool|string|null{
        return $this->forms->getDataDrivenFormValue($formId, $key);
    }

    public function setDataDrivenFormValue(int $formId, string $key, float|bool|string $value) : bool{
        return $this->forms->setDataDrivenFormValue($formId, $key, $value);
    }

    /**
     * Closes one data-driven screen by form ID. Pass null to close all data-driven screens.
     */
    public function closeDataDrivenScreen(?int $formId = null) : bool{
        return $this->forms->closeDataDrivenScreen($formId);
    }

    public function reloadDataDrivenUI() : bool{
        return $this->forms->reloadDataDrivenUI();
    }

    /**
     * Opens dialogue for an NPC in a chunk the player can see.
     */
    public function showNpcDialogue(NPC $npc) : bool{
        return $this->session->showNpcDialogue($npc);
    }

    public function closeNpcDialogue() : void{
        $this->session->closeNpcDialogue();
    }

    /**
     * Closes all server forms and cancels their pending callbacks with Form::SERVER_CLOSED.
     */
    public function closeForms() : void{
        $this->forms->closeAll();
    }

    /**
     * Provides the custom form shown in this player's server settings tab. Pass null to clear it.
     *
     * @param (Closure(Player, array|bool|int|null, ?int) : void)|null $onResponse
     */
    public function setServerSettingsForm(?Form $form, ?Closure $onResponse = null) : void{
        $this->forms->setServerSettings($form, $onResponse);
    }

    /**
     * @internal
     */
    public function getForms() : FormSession{
        return $this->forms;
    }

    /**
     * Hides or resets the selected HUD elements. An empty selection applies to the entire HUD.
     */
    public function setHudVisible(bool $visible, int ...$elements) : void{
        foreach($elements as $element){
            if($element < SetHudPacket::PAPER_DOLL || $element > SetHudPacket::ITEM_TEXT){
                throw new InvalidArgumentException("Unknown HUD element {$element}");
            }
        }

        $this->session->sendDataPacket(SetHudPacket::create($elements === [] ? range(SetHudPacket::PAPER_DOLL, SetHudPacket::ITEM_TEXT) : $elements,
            $visible ? SetHudPacket::RESET : SetHudPacket::HIDE));
    }

    /**
     * Replaces the client's fog stack, from lowest to highest priority. An empty list clears it.
     *
     * @param list<string> $fogIds
     */
    public function setFogStack(array $fogIds) : void{
        foreach($fogIds as $fogId){
            if(!is_string($fogId) || $fogId === ""){
                throw new InvalidArgumentException("Each fog needs a resource pack identifier");
            }
        }

        $this->session->sendDataPacket(PlayerFogPacket::create($fogIds));
    }

    /**
     * Replaces the set of client inputs that are disabled. Pass zero to clear the locks.
     */
    public function setInputLocks(int $locks) : void{
        if(($locks & ~UpdateClientInputLocksPacket::ALL) !== 0){
            throw new InvalidArgumentException("Unknown client input lock flags {$locks}");
        }

        $this->inputLocks = $locks;

        if($this->spawned){
            $this->session->sendDataPacket(UpdateClientInputLocksPacket::create($locks));
        }
    }

    public function getInputLocks() : int{
        return $this->inputLocks ?? UpdateClientInputLocksPacket::NONE;
    }

    public function setControlScheme(int $scheme) : void{
        if($scheme < ClientboundControlSchemeSetPacket::LOCKED_PLAYER_RELATIVE_STRAFE || $scheme > ClientboundControlSchemeSetPacket::PLAYER_RELATIVE_STRAFE){
            throw new InvalidArgumentException("Unknown client control scheme {$scheme}");
        }

        $this->controlScheme = $scheme;

        if($this->spawned){
            $this->session->sendDataPacket(ClientboundControlSchemeSetPacket::create($scheme));
        }
    }

    public function getControlScheme() : int{
        return $this->controlScheme ?? ClientboundControlSchemeSetPacket::LOCKED_PLAYER_RELATIVE_STRAFE;
    }

    /**
     * @internal
     */
    public function resendClientControls() : void{
        if($this->inputLocks !== null){
            $this->session->sendDataPacket(UpdateClientInputLocksPacket::create($this->inputLocks));
        }

        if($this->controlScheme !== null){
            $this->session->sendDataPacket(ClientboundControlSchemeSetPacket::create($this->controlScheme));
        }
    }

    public function registerCameraAimAssistPreset(CameraAimAssistPreset $preset, CameraAimAssistCategory ...$categories) : void{
        if(isset($this->cameraAimAssistPresets[$preset->name])){
            throw new InvalidArgumentException("Duplicate camera aim-assist preset {$preset->name}");
        }

        $added = [];
        foreach($categories as $category){
            if(isset($this->cameraAimAssistCategories[$category->name]) || isset($added[$category->name])){
                throw new InvalidArgumentException("Duplicate camera aim-assist category {$category->name}");
            }
            $added[$category->name] = $category;
        }

        foreach([$preset->defaultCategory, $preset->handCategory, ...array_values($preset->itemSettings)] as $name){
            if($name !== null && !isset($this->cameraAimAssistCategories[$name]) && !isset($added[$name])){
                throw new InvalidArgumentException("Unknown camera aim-assist category {$name}");
            }
        }

        $this->cameraAimAssistCategories += $added;
        $this->cameraAimAssistPresets[$preset->name] = $preset;

        if($this->session->getState() >= NetworkSession::STATE_LOADING){
            $this->session->sendDataPacket(new CameraAimAssistPresetsPacket(array_values($added), [$preset], CameraAimAssistPresetsPacket::ADD));
        }
    }

    /**
     * @internal
     */
    public function sendCameraAimAssistPresets() : void{
        if($this->cameraAimAssistPresets !== []){
            $this->session->sendDataPacket(new CameraAimAssistPresetsPacket(array_values($this->cameraAimAssistCategories), array_values($this->cameraAimAssistPresets), CameraAimAssistPresetsPacket::ADD));
        }
    }

    public function registerCameraSpline(CameraSpline $spline) : void{
        if(isset($this->cameraSplines[$spline->name])){
            throw new InvalidArgumentException("Duplicate camera spline {$spline->name}");
        }

        $this->cameraSplines[$spline->name] = $spline;

        if($this->session->getState() >= NetworkSession::STATE_LOADING){
            $this->sendCameraSplines();
        }
    }

    /**
     * @internal
     */
    public function sendCameraSplines() : void{
        if($this->cameraSplines !== []){
            $this->session->sendDataPacket(new CameraSplinePacket(array_values($this->cameraSplines)));
        }
    }

    public function playCameraSpline(string $name) : bool{
        if(!isset($this->cameraSplines[$name]) || $this->session->getState() !== NetworkSession::STATE_IN_GAME){
            return false;
        }

        $this->clearCameraAimAssist();

        if($this->activeCameraPreset !== CameraPreset::FREE){
            $this->setCamera(CameraPreset::FREE);
        }

        $packet = new CameraInstructionPacket;
        $packet->splineName = $name;
        $this->session->sendDataPacket($packet);
        return true;
    }

    /**
     * Adds a custom preset for this session. Its parent must already be available to the player.
     */
    public function registerCameraPreset(CameraPreset $preset) : void{
        if(preg_match('/^[a-z0-9_]+:[a-z0-9_.-]+$/D', $preset->name) !== 1 || isset($this->cameraPresets[$preset->name])){
            throw new InvalidArgumentException("Invalid or duplicate camera preset {$preset->name}");
        }

        if(!isset($this->cameraPresets[$preset->parent])){
            throw new InvalidArgumentException("Unknown parent camera preset {$preset->parent}");
        }

        $this->cameraPresets[$preset->name] = $preset;

        if($this->session->getState() >= NetworkSession::STATE_LOADING){
            $this->sendCameraPresets();
        }
    }

    /**
     * @internal
     */
    public function sendCameraPresets() : void{
        $this->session->sendDataPacket(new CameraPresetsPacket(array_values($this->cameraPresets)));
    }

    /**
     * Switches this player's camera to a preset. The optional ease duration is in seconds.
     */
    public function setCamera(string $preset, ?Vector3 $position = null, ?float $pitch = null, ?float $yaw = null,
        float $seconds = 0.0, int $easing = CameraInstructionPacket::LINEAR, ?Vector3 $facing = null) : void{
        $index = array_search($preset, array_keys($this->cameraPresets), true);

        if($index === false){
            throw new InvalidArgumentException("Unknown camera preset {$preset}");
        }

        if(!is_finite($seconds) || $seconds < 0.0 || $easing < 0 || $easing > 32){
            throw new InvalidArgumentException("Invalid camera easing type or duration");
        }

        if(($pitch === null) !== ($yaw === null) || ($pitch !== null && $facing !== null)){
            throw new InvalidArgumentException("Supply both pitch and yaw or a facing position");
        }

        foreach([$position?->x, $position?->y, $position?->z, $pitch, $yaw, $facing?->x, $facing?->y, $facing?->z] as $coordinate){
            if($coordinate !== null && !is_finite($coordinate)){
                throw new InvalidArgumentException("Camera coordinates and rotation must be finite");
            }
        }

        if($this->activeCameraPreset !== $preset){
            $this->clearCameraAimAssist();
            $this->activeCameraPreset = $preset;
        }

        $packet = new CameraInstructionPacket;
        $packet->preset = $index;
        $packet->position = $position === null ? null : clone $position;
        $packet->rotation = $pitch === null ? null : [$pitch, $yaw];
        $packet->facing = $facing === null ? null : clone $facing;
        $packet->easeSeconds = $seconds > 0.0 ? $seconds : null;
        $packet->easeType = $easing;
        $this->session->sendDataPacket($packet);
    }

    public function clearCamera() : void{
        $this->clearCameraAimAssist();
        $this->activeCameraPreset = CameraPreset::FIRST_PERSON;

        $packet = new CameraInstructionPacket;
        $packet->clear = true;
        $this->session->sendDataPacket($packet);
    }

    public function getCameraAimAssist() : ?CameraAimAssist{
        return $this->cameraAimAssist;
    }

    public function setCameraAimAssist(CameraAimAssist $settings) : bool{
        if($this->session->getState() !== NetworkSession::STATE_IN_GAME || !$this->supportsCameraAimAssist()){
            return false;
        }

        $this->applyCameraAimAssist($settings, false);
        return true;
    }

    public function clearCameraAimAssist() : void{
        if($this->cameraAimAssist !== null){
            $this->cameraAimAssist = null;
            $this->cameraAimAssistFromPreset = false;
            $this->session->sendDataPacket(new CameraAimAssistPacket(action: CameraAimAssistPacket::CLEAR));
        }
    }

    /**
     * Updates actor targeting priorities using indices from the client's aim-assist registry.
     */
    public function setCameraAimAssistActorPriorities(CameraAimAssistActorPriority ...$priorities) : bool{
        if($priorities === [] || $this->session->getState() !== NetworkSession::STATE_IN_GAME){
            return false;
        }

        $this->session->sendDataPacket(new CameraAimAssistActorPriorityPacket(...$priorities));
        return true;
    }

    /**
     * @internal
     */
    public function handleClientCameraAimAssist(ClientCameraAimAssistPacket $packet) : void{
        if($packet->cameraPreset !== $this->activeCameraPreset){
            return;
        }

        if($packet->action === ClientCameraAimAssistPacket::CLEAR || !$packet->allowAimAssist){
            if($this->cameraAimAssistFromPreset){
                $this->clearCameraAimAssist();
            }
            return;
        }

        if(($this->cameraAimAssist !== null && !$this->cameraAimAssistFromPreset) || !$this->supportsCameraAimAssist()){
            return;
        }

        for($name = $this->activeCameraPreset; $name !== ""; $name = $preset->parent){
            $preset = $this->cameraPresets[$name];

            if($preset->aimAssist !== null){
                $this->applyCameraAimAssist($preset->aimAssist, true);
                return;
            }
        }
    }

    private function supportsCameraAimAssist() : bool{
        $preset = $this->cameraPresets[$this->activeCameraPreset];

        while($preset->parent !== ""){
            $preset = $this->cameraPresets[$preset->parent];
        }

        return in_array($preset->name, [CameraPreset::THIRD_PERSON, CameraPreset::FIXED_BOOM, CameraPreset::FOLLOW_ORBIT, CameraPreset::FREE], true);
    }

    private function applyCameraAimAssist(CameraAimAssist $settings, bool $fromPreset) : void{
        $this->cameraAimAssistFromPreset = $fromPreset;

        if($this->cameraAimAssist != $settings){
            $this->cameraAimAssist = $settings;
            $this->session->sendDataPacket(CameraAimAssistPacket::set($settings));
        }
    }

    /**
     * Fades the screen to an RGB color. Durations are in seconds and RGB components range from 0 to 255.
     */
    public function fadeCamera(float $fadeIn, float $hold, float $fadeOut, int $red = 0, int $green = 0, int $blue = 0) : void{
        foreach([$fadeIn, $hold, $fadeOut] as $seconds){
            if(!is_finite($seconds) || $seconds < 0.0){
                throw new InvalidArgumentException("Camera fade durations must be finite and non-negative");
            }
        }

        foreach([$red, $green, $blue] as $component){
            if($component < 0 || $component > 255){
                throw new InvalidArgumentException("Camera fade colors must be between 0 and 255");
            }
        }

        $packet = new CameraInstructionPacket;
        $packet->fade = true;
        $packet->fadeTimes = [$fadeIn, $hold, $fadeOut];
        $packet->fadeColor = [$red / 255, $green / 255, $blue / 255];
        $this->session->sendDataPacket($packet);
    }

    /**
     * Opens the credits for this player. Returns false if the screen is already open or the player is unavailable.
     */
    public function showCredits() : bool{
        if($this->showingCredits || $this->isDead() || !$this->isOnline() ||
            $this->session->getState() !== NetworkSession::STATE_IN_GAME || $this->session->isChangingDimension()){
            return false;
        }

        $this->showingCredits = true;
        $this->session->sendDataPacket(new ShowCreditsPacket($this->getId()));
        return true;
    }

    public function isShowingCredits() : bool{
        return $this->showingCredits;
    }

    /**
     * @internal
     */
    public function finishCredits() : void{
        if($this->showingCredits){
            $this->showingCredits = false;
            $this->portalTravel->finishEndCredits();
            (new PlayerCreditsFinishedEvent($this))->call();
        }
    }

    /**
     * Asks this player's client to open an Xbox profile by XUID.
     */
    public function showProfile(string $xuid) : bool{
        if(preg_match('/^[1-9][0-9]{0,19}$/D', $xuid) !== 1 ||
            (strlen($xuid) === 20 && strcmp($xuid, "18446744073709551615") > 0)){
            throw new InvalidArgumentException("Invalid Xbox user ID");
        }

        if(!$this->isOnline() || $this->session->getState() !== NetworkSession::STATE_IN_GAME){
            return false;
        }

        $this->session->sendDataPacket(new ShowProfilePacket($xuid));
        return true;
    }

    public function setRichPresence(?string $richPresenceId) : bool{
        if(!$this->isOnline() || $this->session->getState() !== NetworkSession::STATE_IN_GAME){
            return false;
        }

        $this->session->sendDataPacket(new ServerPresenceInfoPacket($richPresenceId));
        return true;
    }

    public function setStoreEntryPoint(?string $storeId, string $storeName = "") : bool{
        if(!$this->isOnline() || $this->session->getState() !== NetworkSession::STATE_IN_GAME){
            return false;
        }

        $this->session->sendDataPacket(new ServerStoreInfoPacket($storeId, $storeName));
        return true;
    }

    public function showStoreOffer(UUID $offerId, StoreOfferRedirectType $redirectType = StoreOfferRedirectType::MARKETPLACE_OFFER) : bool{
        if(!$this->isOnline() || $this->session->getState() !== NetworkSession::STATE_IN_GAME){
            return false;
        }

        $this->session->sendDataPacket(new ShowStoreOfferPacket($offerId, $redirectType));
        return true;
    }

    public function shakeCamera(float $intensity, float $seconds, bool $rotational = false) : void{
        if(!is_finite($intensity) || $intensity < 0.0 || $intensity > 4.0 || !is_finite($seconds) || $seconds < 0.0){
            throw new InvalidArgumentException("Camera shake needs an intensity from 0 to 4 and a non-negative duration");
        }

        $this->session->sendDataPacket(CameraShakePacket::create(CameraShakePacket::ADD, $intensity, $seconds,
            $rotational ? CameraShakePacket::ROTATIONAL : CameraShakePacket::POSITIONAL));
    }

    public function stopCameraShake() : void{
        $this->session->sendDataPacket(CameraShakePacket::create(CameraShakePacket::STOP));
    }

    public function playScreenAnimation(int $effectId) : void{
        if($this->spawned){
            $this->session->sendDataPacket(new OnScreenTextureAnimationPacket($effectId));
        }
    }

    /**
     * @param list<string> $steps Texture shift step names from the player's resource pack.
     */
    public function initializeTextureShift(string $collection, array $steps) : bool{
        if($steps === [] || !array_is_list($steps)){
            throw new InvalidArgumentException("Texture shift steps must be a non-empty list");
        }

        foreach($steps as $step){
            if(!is_string($step) || $step === ""){
                throw new InvalidArgumentException("Texture shift step names must be non-empty strings");
            }
        }

        return $this->sendTextureShift(new ClientboundTextureShiftPacket(TextureShiftAction::INITIALIZE, $collection, allSteps: $steps));
    }

    public function startTextureShift(string $collection, string $fromStep, string $toStep, int $ticks) : bool{
        if($fromStep === "" || $toStep === "" || $ticks < 0){
            throw new InvalidArgumentException("Texture shifts need source and destination steps and a non-negative duration");
        }

        return $this->sendTextureShift(new ClientboundTextureShiftPacket(TextureShiftAction::START, $collection, $fromStep, $toStep, totalTicks: $ticks));
    }

    public function setTextureShiftEnabled(string $collection, bool $enabled) : bool{
        return $this->sendTextureShift(new ClientboundTextureShiftPacket(TextureShiftAction::SET_ENABLED, $collection, enabled: $enabled));
    }

    public function syncTextureShift(string $collection, string $fromStep, string $toStep, int $currentTicks, int $totalTicks, bool $enabled = true) : bool{
        if($fromStep === "" || $toStep === "" || $currentTicks < 0 || $currentTicks > $totalTicks){
            throw new InvalidArgumentException("Texture shift progress must be within the duration and include both steps");
        }

        return $this->sendTextureShift(new ClientboundTextureShiftPacket(TextureShiftAction::SYNC, $collection, $fromStep, $toStep, currentTicks: $currentTicks, totalTicks: $totalTicks, enabled: $enabled));
    }

    private function sendTextureShift(ClientboundTextureShiftPacket $packet) : bool{
        if($packet->collectionName === ""){
            throw new InvalidArgumentException("Texture shift collection name cannot be empty");
        }

        if($this->session->getState() !== NetworkSession::STATE_IN_GAME){
            return false;
        }

        $this->session->sendDataPacket($packet);
        return true;
    }

    /**
     * @param float|Vector3|list<array{float, Vector3}>|null $value
     */
    public function setGraphicsOverride(GraphicsOverrideParameterType $parameter, string $biome, float|Vector3|array|null $value) : void{
        if($this->spawned){
            $this->session->sendDataPacket(GraphicsOverrideParameterPacket::create($parameter, $biome, $value));
        }
    }

    public function sendMobPropertyChange(Mob $mob, string $property, bool|string|int|float $value) : bool{
        if(!$this->canSendEntityProperty($mob)){
            return false;
        }

        $this->session->sendDataPacket(ChangeMobPropertyPacket::create($mob->getId(), $property, $value));
        return true;
    }

    public function setEntityPropertyOverride(Entity $entity, string $property, bool|int|float|string|null $value) : bool{
        if(!$this->canSendEntityProperty($entity)){
            return false;
        }

        [$index, $encoded] = EntityProperties::resolveOverride($entity->getNetworkTypeId(), $property, $value);
        $action = match(true){
            $encoded === null => EntityPropertyOverrideAction::REMOVE,
            is_int($encoded) => EntityPropertyOverrideAction::SET_INT,
            default => EntityPropertyOverrideAction::SET_FLOAT
        };

        $this->session->sendDataPacket(new PlayerUpdateEntityOverridesPacket($entity->getId(), $index, $action, $encoded));
        return true;
    }

    public function clearEntityPropertyOverrides(Entity $entity) : bool{
        if(!$this->canSendEntityProperty($entity)){
            return false;
        }

        $this->session->sendDataPacket(new PlayerUpdateEntityOverridesPacket($entity->getId()));
        return true;
    }

    private function canSendEntityProperty(Entity $entity) : bool{
        return $this->spawned && $this->isOnline() && !$entity->isClosed() && $entity->getWorld() === $this->world &&
            ($entity === $this || isset($entity->getViewers()[$this->id]));
    }

    public function addDebugMarker(Vector3 $position, string $text, int $argb = 0xffffffff, int $milliseconds = 5000) : void{
        $this->session->sendDataPacket(ClientboundDebugRendererPacket::addCube($position, $text, $argb, $milliseconds));
    }

    public function clearDebugMarkers() : void{
        $this->session->sendDataPacket(new ClientboundDebugRendererPacket);
    }

    public function drawDebugLine(Vector3 $start, Vector3 $end, int $argb = 0xffffffff, float $seconds = 5.0, ?int $id = null) : int{
        $shape = PrimitiveShape::create(PrimitiveShapeType::LINE, $start, $end, $this->world->getDimension(), $argb, $seconds, $id);
        $this->session->sendDataPacket(new PrimitiveShapesPacket([$shape]));
        return $shape->id;
    }

    public function drawDebugBox(Vector3 $position, Vector3 $bounds, int $argb = 0xffffffff, float $seconds = 5.0, ?int $id = null) : int{
        $shape = PrimitiveShape::create(PrimitiveShapeType::BOX, $position, $bounds, $this->world->getDimension(), $argb, $seconds, $id);
        $this->session->sendDataPacket(new PrimitiveShapesPacket([$shape]));
        return $shape->id;
    }

    public function removeDebugShape(int $id) : void{
        $this->session->sendDataPacket(new PrimitiveShapesPacket([PrimitiveShape::remove($id)]));
    }

    /**
     * @internal
     */
    public function handleOnlineMusicRequest(int $requestId, string $soundEventName) : void{
        if(isset($this->pendingOnlineMusicRequests[$requestId])){
            return;
        }

        $canDefer = count($this->pendingOnlineMusicRequests) < self::MAX_PENDING_ONLINE_MUSIC_REQUESTS;
        $request = new PlayerOnlineMusicRequestEvent($this, $requestId, $soundEventName, $canDefer);
        $request->call();
        $response = $request->getResponse();

        if($this->closed || $this->session->getState() !== NetworkSession::STATE_IN_GAME){
            return;
        }

        if($response->state === MusicPlaybackState::PENDING){
            $this->pendingOnlineMusicRequests[$requestId] = [$request, $this->getServer()->getCurrentTick() + self::ONLINE_MUSIC_TIMEOUT_TICKS];
        }

        $this->session->sendDataPacket($response);
    }

    /**
     * Completes a deferred request. Keep the original event to identify the pending request.
     */
    public function completeOnlineMusicRequest(PlayerOnlineMusicRequestEvent $request, MusicPlaybackState $state, ?OnlineMusicTrack $track = null) : bool{
        $requestId = $request->getRequestId();
        $pending = $this->pendingOnlineMusicRequests[$requestId] ?? null;

        if($pending === null || $pending[0] !== $request || $state === MusicPlaybackState::PENDING ||
            $this->getServer()->getCurrentTick() >= $pending[1] || $this->closed || $this->session->getState() !== NetworkSession::STATE_IN_GAME){
            return false;
        }

        $response = new ClientboundOnlineMusicPlaybackResponsePacket($requestId, $state, $track);
        unset($this->pendingOnlineMusicRequests[$requestId]);
        $this->session->sendDataPacket($response);
        return true;
    }

    /**
     * @internal
     */
    public function expireOnlineMusicRequests(int $currentTick) : void{
        foreach($this->pendingOnlineMusicRequests as $requestId => [, $deadline]){
            if($currentTick >= $deadline){
                unset($this->pendingOnlineMusicRequests[$requestId]);
                $this->session->sendDataPacket(new ClientboundOnlineMusicPlaybackResponsePacket($requestId));
            }
        }
    }

    /**
     * Shows a playback failure report to this player.
     *
     * @param list<MusicPlaybackFailure> $failures
     */
    public function sendMusicPlaybackFailures(array $failures) : bool{
        if($failures === [] || $this->closed || $this->session->getState() !== NetworkSession::STATE_IN_GAME){
            return false;
        }

        $this->session->sendDataPacket(new ClientboundMusicPlaybackFailurePacket($failures));
        return true;
    }

    /**
     * Stores a track verified by the plugin for this session. Expiration is in Unix seconds.
     */
    public function registerAudioContent(string $contentId, OnlineMusicTrack $track, int $expiresAt) : bool{
        AudioContentRegistration::validateContentId($contentId);
        $now = time();
        $state = $this->session->getState();

        if($expiresAt <= $now || $this->closed || $state < NetworkSession::STATE_SPAWNING || $state > NetworkSession::STATE_IN_GAME){
            return false;
        }

        foreach($this->registeredAudioContent as $id => [, $expiration]){
            if($expiration <= $now){
                unset($this->registeredAudioContent[$id]);
            }
        }

        if(!isset($this->registeredAudioContent[$contentId]) && count($this->registeredAudioContent) >= self::MAX_REGISTERED_AUDIO_CONTENT){
            return false;
        }

        $this->registeredAudioContent[$contentId] = [$track, $expiresAt];
        return true;
    }

    public function getRegisteredAudioContent(string $contentId) : ?OnlineMusicTrack{
        $entry = $this->registeredAudioContent[$contentId] ?? null;

        if($entry === null || $entry[1] <= time()){
            unset($this->registeredAudioContent[$contentId]);
            return null;
        }

        return $entry[0];
    }

    public function unregisterAudioContent(string $contentId) : void{
        unset($this->registeredAudioContent[$contentId]);
    }

    /**
     * Plays signed audio to this player and returns its sound handle.
     */
    public function playAudioContent(OnlineMusicTrack $track, PlaySoundPacket $sound, AudioContentPlaybackType $type = AudioContentPlaybackType::SOUND) : ?int{
        if($this->closed || $this->session->getState() !== NetworkSession::STATE_IN_GAME){
            return null;
        }

        $options = clone $sound;
        $options->soundHandle = PlaySoundPacket::allocateHandle();
        $this->session->sendDataPacket(new ClientboundPlayAudioContentPacket($track, $type, $options));
        return $options->soundHandle;
    }

    /**
     * Plays a Bedrock named sound only to this player. With no position it plays at the player.
     */
    public function playSound(string $sound, ?Vector3 $position = null, float $volume = 1.0, float $pitch = 1.0) : void{
        $this->session->sendDataPacket(PlaySoundPacket::create($sound, $position ?? $this->position, $volume, $pitch));
    }

    /**
     * Starts a sound and returns the handle used to update it for this player.
     */
    public function playTrackedSound(string $sound, ?Vector3 $position = null, float $volume = 1.0, float $pitch = 1.0) : int{
        $packet = PlaySoundPacket::create($sound, $position ?? $this->position, $volume, $pitch);
        $handle = PlaySoundPacket::allocateHandle();
        $packet->soundHandle = $handle;
        $this->session->sendDataPacket($packet);
        return $handle;
    }

    /**
     * Updates one sound instance. The value is volume, pitch, fade duration or seek time,
     * depending on the update type. Fade and seek times are in seconds.
     */
    public function updateTrackedSound(int $handle, int $type, float $value = 0.0, float $targetVolume = 0.0) : void{
        $this->session->sendDataPacket(ClientboundUpdateSoundDataPacket::create($handle, $type, $value, $targetVolume));
    }

    /**
     * Stops a named sound for this player. Pass null to stop all sounds.
     */
    public function stopSound(?string $sound = null) : void{
        $packet = StopSoundPacket::create($sound ?? "");
        $packet->stopAll = $sound === null;
        $this->session->sendDataPacket($packet);
    }

    public function sendGameTestResult(string $name, ?string $error = null) : bool{
        if(!$this->spawned || !$this->isOnline()){
            return false;
        }

        $this->session->sendDataPacket(new GameTestResultsPacket($name, $error));
        return true;
    }

    public function sendStructureTemplate(string $name, StructureTemplateResponseType $type, ?StructureTemplate $template = null) : bool{
        if(!$this->spawned || !$this->isOnline()){
            return false;
        }

        $this->session->sendDataPacket(new StructureTemplateDataResponsePacket($name, $type, $template), true);
        return true;
    }

    public function sendExperienceOrbVisual(Vector3 $position, int $amount = 1) : bool{
        if(!$this->spawned || !$this->isOnline()){
            return false;
        }

        $this->session->sendDataPacket(new SpawnExperienceOrbPacket($position->x, $position->y, $position->z, $amount));
        return true;
    }

    public function sendScriptMessage(string $identifier, string $message) : bool{
        if($identifier === "" || strlen($identifier) > ScriptMessagePacket::MAX_IDENTIFIER_BYTES ||
            strlen($message) > ScriptMessagePacket::MAX_MESSAGE_BYTES){
            throw new InvalidArgumentException("Invalid script message identifier or length");
        }

        if(!$this->spawned || !$this->isOnline()){
            return false;
        }

        $this->session->sendDataPacket(new ScriptMessagePacket($identifier, $message));
        return true;
    }

    private function sendText(TextPacket $packet) : void{
        if($packet->message !== ""){
            $this->session->sendDataPacket($packet);
        }
    }

    public function isOp() : bool{
        return $this->session->getServer()->getOperatorList()->isOperator($this->getXuid());
    }

    public function setOp(bool $op) : void{
        $operators = $this->session->getServer()->getOperatorList();

        if($op){
            $operators->add($this->getXuid(), $this->getName());
        }else{
            $operators->remove($this->getXuid());
        }

        $this->session->sendAbilities();
        $this->session->sendAvailableCommands();
    }

    public function getBedrockPermissionLevel() : BedrockPermissionLevel{
        return $this->isOp() ? BedrockPermissionLevel::OPERATOR : BedrockPermissionLevel::MEMBER;
    }

    public function getPermissionLevel() : PermissionLevel{
        return $this->isOp() ? PermissionLevel::OPERATOR : PermissionLevel::PUBLIC;
    }

    protected function onPermissionsChanged() : void{
        if($this->session->getState() === NetworkSession::STATE_IN_GAME){
            $this->session->sendAvailableCommands();
        }
    }

    protected function getPermissionManager() : PermissionManager{
        return $this->session->getServer()->getPermissionManager();
    }

    public function close() : void{
        if($this->closed){
            return;
        }

        $this->showingCredits = false;
        $this->forms->clear();
        $this->matchmakingState = null;
        $this->partyInfo = null;
        $this->pendingPartyDestination = null;
        $this->pendingOnlineMusicRequests = [];
        $this->registeredAudioContent = [];
        $this->updateCursorItemDrag(false);
        $this->clearPermissionAttachments();
        $this->leaveBed(false);
        $this->vehicle?->removePassenger($this, null, true);

        foreach($this->world->getEntities() as $entity){
            $entity->despawnFrom($this, false);
        }

        parent::close();
    }
}