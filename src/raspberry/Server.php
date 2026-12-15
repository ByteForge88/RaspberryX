<?php

declare(strict_types=1);

namespace raspberry;

use raspberry\entity\ActorIdentifierRegistry;

use raspberry\gametest\GameTests;

use raspberry\native\Native;

use raspberry\network\mcpe\auth\AuthenticatedLogin;
use raspberry\network\mcpe\auth\LoginAuthenticator;
use raspberry\network\mcpe\convert\ItemTranslator;
use raspberry\network\mcpe\convert\BlockTranslator;
use raspberry\network\mcpe\convert\ItemTypeDictionary;
use raspberry\network\mcpe\convert\BiomeDefinitionAdapter;
use raspberry\network\mcpe\convert\EntityPropertyAdapter;
use raspberry\network\mcpe\NetworkSession;
use raspberry\network\mcpe\protocol\ChunkRadiusUpdatedPacket;
use raspberry\network\mcpe\protocol\CreativeContentPacket;
use raspberry\network\mcpe\protocol\BiomeDefinitionListPacket;
use raspberry\network\mcpe\protocol\SyncActorPropertyPacket;
use raspberry\network\mcpe\protocol\AvailableActorIdentifiersPacket;
use raspberry\network\mcpe\protocol\SpawnExperienceOrbPacket;
use raspberry\network\mcpe\protocol\DisconnectPacket;
use raspberry\network\mcpe\protocol\ItemRegistryPacket;
use raspberry\network\mcpe\protocol\JigsawStructureDataPacket;
use raspberry\network\mcpe\protocol\StructureTemplateDataRequestPacket;
use raspberry\network\mcpe\protocol\CommandBlockUpdatePacket;
use raspberry\network\mcpe\protocol\StructureBlockUpdatePacket;
use raspberry\network\mcpe\protocol\StructureTemplateDataResponsePacket;
use raspberry\network\mcpe\protocol\GameTestRequestPacket;
use raspberry\network\mcpe\protocol\GameTestResultsPacket;
use raspberry\network\mcpe\protocol\LevelChunkPacket;
use raspberry\network\mcpe\protocol\SubChunkPacket;
use raspberry\network\mcpe\protocol\SubChunkRequestPacket;
use raspberry\network\mcpe\protocol\LoginPacket;
use raspberry\network\mcpe\protocol\NetworkChunkPublisherUpdatePacket;
use raspberry\network\mcpe\protocol\NetworkSettingsPacket;
use raspberry\network\mcpe\protocol\NetworkStackLatencyPacket;
use raspberry\network\mcpe\protocol\PacketBatch;
use raspberry\network\mcpe\protocol\PacketRegistry;
use raspberry\network\mcpe\protocol\PacketTranslator;
use raspberry\network\mcpe\protocol\PlayStatusPacket;
use raspberry\network\mcpe\protocol\ProtocolInfo;
use raspberry\network\mcpe\protocol\RequestChunkRadiusPacket;
use raspberry\network\mcpe\protocol\RequestNetworkSettingsPacket;
use raspberry\network\mcpe\protocol\ResourcePackChunkDataPacket;
use raspberry\network\mcpe\protocol\ResourcePackChunkRequestPacket;
use raspberry\network\mcpe\protocol\ResourcePackClientResponsePacket;
use raspberry\network\mcpe\protocol\ClientCacheStatusPacket;
use raspberry\network\mcpe\protocol\ClientCacheBlobStatusPacket;
use raspberry\network\mcpe\protocol\ClientCacheMissResponsePacket;
use raspberry\network\mcpe\protocol\ResourcePackDataInfoPacket;
use raspberry\network\mcpe\resourcepack\ResourcePackRegistry;
use raspberry\network\mcpe\protocol\ResourcePacksInfoPacket;
use raspberry\network\mcpe\protocol\ResourcePacksReadyForValidationPacket;
use raspberry\network\mcpe\protocol\ServerboundPackSettingChangePacket;
use raspberry\network\mcpe\protocol\ResourcePackStackPacket;
use raspberry\network\mcpe\protocol\SetLocalPlayerAsInitializedPacket;
use raspberry\network\mcpe\protocol\SetHealthPacket;
use raspberry\network\mcpe\protocol\SpawnParticleEffectPacket;
use raspberry\network\mcpe\protocol\StartGamePacket;
use raspberry\network\mcpe\protocol\VoxelShapesPacket;
use raspberry\network\mcpe\protocol\AddPlayerPacket;
use raspberry\network\mcpe\protocol\MoveActorAbsolutePacket;
use raspberry\network\mcpe\protocol\MoveActorDeltaPacket;
use raspberry\network\mcpe\protocol\ServerPlayerPostMovePositionPacket;
use raspberry\network\mcpe\protocol\PlayerListPacket;
use raspberry\network\mcpe\protocol\PlayerSkinPacket;
use raspberry\network\mcpe\protocol\RemoveActorPacket;
use raspberry\network\mcpe\protocol\TextPacket;
use raspberry\network\mcpe\protocol\PacketViolationWarningPacket;
use raspberry\network\mcpe\protocol\ServerboundDiagnosticsPacket;
use raspberry\network\mcpe\protocol\ClientMovementPredictionSyncPacket;
use raspberry\network\mcpe\protocol\SetTitlePacket;
use raspberry\network\mcpe\protocol\ToastRequestPacket;
use raspberry\network\mcpe\protocol\AwardAchievementPacket;
use raspberry\network\mcpe\protocol\ModalFormRequestPacket;
use raspberry\network\mcpe\protocol\NpcDialoguePacket;
use raspberry\network\mcpe\protocol\NpcRequestPacket;
use raspberry\network\mcpe\protocol\ModalFormResponsePacket;
use raspberry\network\mcpe\protocol\ClientboundCloseFormPacket;
use raspberry\network\mcpe\protocol\ClientboundDataDrivenUIShowScreenPacket;
use raspberry\network\mcpe\protocol\ClientboundDataDrivenUICloseScreenPacket;
use raspberry\network\mcpe\protocol\ClientboundDataDrivenUIReloadPacket;
use raspberry\network\mcpe\protocol\ServerboundDataDrivenScreenClosedPacket;
use raspberry\network\mcpe\protocol\ClientboundDataStorePacket;
use raspberry\network\mcpe\protocol\ServerboundDataStorePacket;
use raspberry\network\mcpe\protocol\ServerSettingsRequestPacket;
use raspberry\network\mcpe\protocol\ServerSettingsResponsePacket;
use raspberry\network\mcpe\protocol\SetHudPacket;
use raspberry\network\mcpe\protocol\LocatorBarPacket;
use raspberry\network\mcpe\protocol\PlayerLocationPacket;
use raspberry\network\mcpe\protocol\ShowCreditsPacket;
use raspberry\network\mcpe\protocol\ShowProfilePacket;
use raspberry\network\mcpe\protocol\ServerPresenceInfoPacket;
use raspberry\network\mcpe\protocol\ServerStoreInfoPacket;
use raspberry\network\mcpe\protocol\ShowStoreOfferPacket;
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
use raspberry\network\mcpe\protocol\ClientboundUpdateSoundDataPacket;
use raspberry\network\mcpe\protocol\RecordStartedPacket;
use raspberry\network\mcpe\protocol\BossEventPacket;
use raspberry\network\mcpe\protocol\SetDisplayObjectivePacket;
use raspberry\network\mcpe\protocol\RemoveObjectivePacket;
use raspberry\network\mcpe\protocol\SetScorePacket;
use raspberry\network\mcpe\protocol\SetScoreboardIdentityPacket;
use raspberry\network\mcpe\protocol\AnvilDamagePacket;
use raspberry\network\mcpe\protocol\AvailableCommandsPacket;
use raspberry\network\mcpe\protocol\CommandOutputPacket;
use raspberry\network\mcpe\protocol\CommandRequestPacket;
use raspberry\network\mcpe\protocol\SettingsCommandPacket;
use raspberry\network\mcpe\protocol\ScriptMessagePacket;
use raspberry\network\mcpe\protocol\UpdateSoftEnumPacket;
use raspberry\network\mcpe\protocol\SetPlayerGameTypePacket;
use raspberry\network\mcpe\protocol\UpdatePlayerGameTypePacket;
use raspberry\network\mcpe\protocol\SetCommandsEnabledPacket;
use raspberry\network\mcpe\protocol\SimpleEventPacket;
use raspberry\network\mcpe\protocol\RequestPermissionsPacket;
use raspberry\network\mcpe\protocol\UpdateClientOptionsPacket;
use raspberry\network\mcpe\protocol\UpdateAbilitiesPacket;
use raspberry\network\mcpe\protocol\RequestAbilityPacket;
use raspberry\network\mcpe\protocol\UpdateAdventureSettingsPacket;
use raspberry\network\mcpe\protocol\UpdateAttributesPacket;
use raspberry\network\mcpe\protocol\SetActorDataPacket;
use raspberry\network\mcpe\protocol\ChangeMobPropertyPacket;
use raspberry\network\mcpe\protocol\PlayerUpdateEntityOverridesPacket;
use raspberry\network\mcpe\protocol\SetActorLinkPacket;
use raspberry\network\mcpe\protocol\SetActorMotionPacket;
use raspberry\network\mcpe\protocol\ActorEventPacket;
use raspberry\network\mcpe\protocol\DeathInfoPacket;
use raspberry\network\mcpe\protocol\MovePlayerPacket;
use raspberry\network\mcpe\protocol\RespawnPacket;
use raspberry\network\mcpe\protocol\SetSpawnPositionPacket;
use raspberry\network\mcpe\protocol\InventoryContentPacket;
use raspberry\network\mcpe\protocol\SetPlayerInventoryOptionsPacket;
use raspberry\network\mcpe\protocol\SetPlayerFurnaceOptionsPacket;
use raspberry\network\mcpe\protocol\InventorySlotPacket;
use raspberry\network\mcpe\protocol\MobEquipmentPacket;
use raspberry\network\mcpe\protocol\MobArmorEquipmentPacket;
use raspberry\network\mcpe\protocol\PlayerArmorDamagePacket;
use raspberry\network\mcpe\protocol\PlayerToggleArmorVisibilityRequestPacket;
use raspberry\network\mcpe\protocol\ContainerOpenPacket;
use raspberry\network\mcpe\protocol\UpdateEquipPacket;
use raspberry\network\mcpe\protocol\UpdateTradePacket;
use raspberry\network\mcpe\protocol\ContainerClosePacket;
use raspberry\network\mcpe\protocol\ServerboundCursorItemDragPacket;
use raspberry\network\mcpe\protocol\ClientboundMatchmakingStatePacket;
use raspberry\network\mcpe\protocol\ServerboundMatchmakingCancelPacket;
use raspberry\network\mcpe\protocol\PartyChangedPacket;
use raspberry\network\mcpe\protocol\SendPartyDestinationCookiePacket;
use raspberry\network\mcpe\protocol\PartyDestinationCookieResponsePacket;
use raspberry\network\mcpe\protocol\VirtualContainerClosePacket;
use raspberry\network\mcpe\protocol\VirtualContainerOpenPacket;
use raspberry\network\mcpe\protocol\ServerboundRequestOnlineMusicPlaybackPacket;
use raspberry\network\mcpe\protocol\ClientboundOnlineMusicPlaybackResponsePacket;
use raspberry\network\mcpe\protocol\ClientboundMusicPlaybackFailurePacket;
use raspberry\network\mcpe\protocol\ClientboundPlayAudioContentPacket;
use raspberry\network\mcpe\protocol\ServerboundRegisterAudioContentPacket;
use raspberry\network\mcpe\protocol\ClientboundStonecutterSetRecipePacket;
use raspberry\network\mcpe\protocol\ServerboundStonecutterSetRecipePacket;
use raspberry\network\mcpe\protocol\ContainerSetDataPacket;
use raspberry\network\mcpe\protocol\PlayerHotbarPacket;
use raspberry\network\mcpe\protocol\PlayerEnchantOptionsPacket;
use raspberry\network\mcpe\protocol\PlayerAuthInputPacket;
use raspberry\network\mcpe\protocol\InteractPacket;
use raspberry\network\mcpe\protocol\ItemStackRequestPacket;
use raspberry\network\mcpe\protocol\ItemStackResponsePacket;
use raspberry\network\mcpe\protocol\InventoryTransactionPacket;
use raspberry\network\mcpe\protocol\PositionTrackingDBClientRequestPacket;
use raspberry\network\mcpe\protocol\PositionTrackingDBServerBroadcastPacket;
use raspberry\network\mcpe\protocol\AddItemActorPacket;
use raspberry\network\mcpe\protocol\AddPaintingPacket;
use raspberry\network\mcpe\protocol\TakeItemActorPacket;
use raspberry\network\mcpe\protocol\CraftingDataPacket;
use raspberry\network\mcpe\protocol\UnlockedRecipesPacket;
use raspberry\network\mcpe\protocol\UpdateBlockPacket;
use raspberry\network\mcpe\protocol\UpdateBlockSyncedPacket;
use raspberry\network\mcpe\protocol\UpdateSubChunkBlocksPacket;
use raspberry\network\mcpe\protocol\MobEffectPacket;
use raspberry\network\mcpe\protocol\AddActorPacket;
use raspberry\network\mcpe\protocol\MotionPredictionHintsPacket;
use raspberry\network\mcpe\protocol\CorrectPlayerMovePredictionPacket;
use raspberry\network\mcpe\protocol\MovementEffectPacket;
use raspberry\network\mcpe\protocol\StopSoundPacket;
use raspberry\network\mcpe\protocol\LevelEventPacket;
use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\AnimatePacket;
use raspberry\network\mcpe\protocol\AnimateEntityPacket;
use raspberry\network\mcpe\protocol\EmotePacket;
use raspberry\network\mcpe\protocol\EmoteListPacket;
use raspberry\network\mcpe\protocol\PlayerActionPacket;
use raspberry\network\mcpe\protocol\LevelEventGenericPacket;
use raspberry\network\mcpe\protocol\BlockActorDataPacket;
use raspberry\network\mcpe\protocol\BlockEventPacket;
use raspberry\network\mcpe\protocol\OpenSignPacket;
use raspberry\network\mcpe\protocol\LecternUpdatePacket;
use raspberry\network\mcpe\protocol\BookEditPacket;
use raspberry\network\mcpe\protocol\ClientboundMapItemDataPacket;
use raspberry\network\mcpe\protocol\MapInfoRequestPacket;
use raspberry\network\mcpe\protocol\BlockPickRequestPacket;
use raspberry\network\mcpe\protocol\GuiDataPickItemPacket;
use raspberry\network\mcpe\protocol\ActorPickRequestPacket;
use raspberry\network\mcpe\protocol\PlayerToggleCrafterSlotRequestPacket;
use raspberry\network\mcpe\protocol\SetTimePacket;
use raspberry\network\mcpe\protocol\ServerStatsPacket;
use raspberry\network\mcpe\protocol\SyncWorldClocksPacket;
use raspberry\network\mcpe\protocol\ClientboundAttributeLayerSyncPacket;
use raspberry\network\mcpe\protocol\TrimDataPacket;
use raspberry\network\mcpe\protocol\TickingAreasLoadStatusPacket;
use raspberry\network\mcpe\protocol\SetDifficultyPacket;
use raspberry\network\mcpe\protocol\SetDefaultGameTypePacket;
use raspberry\network\mcpe\protocol\TransferPacket;
use raspberry\network\mcpe\protocol\GameRulesChangedPacket;
use raspberry\network\mcpe\protocol\PlayerStartItemCooldownPacket;
use raspberry\network\mcpe\protocol\CompletedUsingItemPacket;
use raspberry\network\mcpe\protocol\ChangeDimensionPacket;
use raspberry\network\mcpe\protocol\ServerboundLoadingScreenPacket;
use raspberry\network\nethernet\NetherNetIdentity;
use raspberry\network\nethernet\NetherNetTransport;

use raspberry\command\CommandEnum;
use raspberry\command\CommandMap;
use raspberry\command\SimpleCommandMap;
use raspberry\command\CommandFeedback;
use raspberry\command\CommandSender;
use raspberry\command\CommandWords;
use raspberry\command\ConsoleCommandSender;

use raspberry\command\defaults\DeopCommand;
use raspberry\command\defaults\GamemodeCommand;
use raspberry\command\defaults\HelpCommand;
use raspberry\command\defaults\KickCommand;
use raspberry\command\defaults\BanCommand;
use raspberry\command\defaults\BanIpCommand;
use raspberry\command\defaults\BanListCommand;
use raspberry\command\defaults\PardonCommand;
use raspberry\command\defaults\PardonIpCommand;
use raspberry\command\defaults\WhitelistCommand;
use raspberry\command\defaults\MeCommand;
use raspberry\command\defaults\KillCommand;
use raspberry\command\defaults\DefaultGamemodeCommand;
use raspberry\command\defaults\DifficultyCommand;
use raspberry\command\defaults\SaveOnCommand;
use raspberry\command\defaults\SaveOffCommand;
use raspberry\command\defaults\StatusCommand;
use raspberry\command\defaults\SeedCommand;
use raspberry\command\defaults\GarbageCollectorCommand;
use raspberry\command\defaults\ParticleCommand;
use raspberry\command\defaults\TransferServerCommand;
use raspberry\command\defaults\DumpMemoryCommand;
use raspberry\command\defaults\ListCommand;
use raspberry\command\defaults\OpCommand;
use raspberry\command\defaults\SaveCommand;
use raspberry\command\defaults\SetWorldSpawnCommand;
use raspberry\command\defaults\SpawnpointCommand;
use raspberry\command\defaults\TeleportCommand;
use raspberry\command\defaults\SayCommand;
use raspberry\command\defaults\StopCommand;
use raspberry\command\defaults\TellCommand;
use raspberry\command\defaults\TitleCommand;
use raspberry\command\defaults\VersionCommand;
use raspberry\command\defaults\PluginsCommand;
use raspberry\command\defaults\ClearCommand;
use raspberry\command\defaults\EffectCommand;
use raspberry\command\defaults\EnchantCommand;
use raspberry\command\defaults\GiveCommand;
use raspberry\command\defaults\SummonCommand;
use raspberry\command\defaults\TimeCommand;
use raspberry\command\defaults\DaylockCommand;
use raspberry\command\defaults\ToggleDownfallCommand;
use raspberry\command\defaults\WeatherCommand;
use raspberry\command\defaults\XpCommand;
use raspberry\command\defaults\TickingareaCommand;
use raspberry\command\defaults\GameruleCommand;

use raspberry\console\ConsoleReader;

use raspberry\event\player\PlayerChatEvent;
use raspberry\event\player\PlayerDeathEvent;
use raspberry\event\player\PlayerJoinEvent;
use raspberry\event\player\PlayerQuitEvent;
use raspberry\event\server\ServerCommandEvent;

use raspberry\permission\OperatorList;
use raspberry\permission\PermissionManager;

use raspberry\player\AccessControl;
use raspberry\player\GameMode;
use raspberry\player\Player;
use raspberry\player\PlayerDataStorage;

use raspberry\plugin\PluginLoadOrder;
use raspberry\plugin\PluginManager;
use raspberry\plugin\PluginCommand;
use raspberry\plugin\content\CustomContent;

use raspberry\crafting\CraftingManager;
use raspberry\inventory\CreativeInventory;

use raspberry\item\Item;

use raspberry\world\structure\StructureTemplates;
use raspberry\world\Difficulty;
use raspberry\world\WorldManager;
use raspberry\world\map\MapManager;
use raspberry\world\generator\FlatGenerator;
use raspberry\world\generator\GeneratorFactory;

use raspberry\lang\Language;
use raspberry\lang\Translation;

use raspberry\utils\Config;
use raspberry\utils\Logger;
use raspberry\utils\TextFormat;
use raspberry\utils\UpdateChecker;

use raspberry\block\BlockStateRegistry;
use raspberry\block\Lodestones;

use React\EventLoop\Loop;

use Symfony\Component\Filesystem\Path;

use stdClass;
use Throwable;
use LogicException;
use RuntimeException;
use UnexpectedValueException;
use InvalidArgumentException;

use function array_sum;
use function count;
use function filter_var;
use function function_exists;
use function hrtime;
use function is_dir;
use function max;
use function mb_strtolower;
use function min;
use function pcntl_async_signals;
use function pcntl_signal;
use function sprintf;
use function str_contains;
use function array_keys;
use function array_values;
use function preg_match;
use function preg_split;
use function random_int;
use function strcmp;
use function trim;
use function ltrim;
use function unpack;
use function implode;
use function sapi_windows_set_ctrl_handler;
use function str_starts_with;
use function strlen;
use function strtolower;

class Server{

    public const array DEFAULT_PROPERTIES = [
        "language" => Language::FALLBACK,
        "server-name" => ServerInfo::NAME,
        "server-ip" => "0.0.0.0",
        "server-port" => 19132,
        "max-players" => 20,
        "gamemode" => "survival",
        "difficulty" => "normal",
        "view-distance" => 8,
        "tick-distance" => 4,
        "world-name" => "world",
        "world-generator" => GeneratorFactory::DEFAULT,
        "flat-layers" => FlatGenerator::DEFAULT_PRESET,
        "world-seed" => "",
        "spawn-chunk-radius" => 4,
        "auto-save-interval" => 300,
        "keep-inventory" => false,
        "pvp" => true,
        "allow-cheats" => false,
        "debug-logging" => false
    ];

    private const int TICKS_PER_SECOND = 20;
    private const int TICK_SAMPLES = 100;

    private string $dataPath;

    private Config $properties;

    private Logger $logger;

    private Language $language;

    private int $startTime;

    /** ticks between auto-saves, 0 = off */
    private int $autoSaveTicks = 0;

    private bool $autoSaveEnabled = true;

    private ?UpdateChecker $updateChecker = null;

    private bool $running = false;
    private int $currentTick = 0;
    private ?int $lastTickStartedAt = null;
    private float $ticksPerSecond = self::TICKS_PER_SECOND;
    private float $tickTime = 0.0;

    /**
     * @var array<int, int> Tick intervals in nanoseconds.
     */
    private array $tickIntervals = [];

    /**
     * @var array<int, float> Tick durations in milliseconds.
     */
    private array $tickTimes = [];

    private string $serverName = ServerInfo::NAME;

    private string $motd = ServerInfo::NAME;
    private int $maxPlayers = 20;
    private int $viewDistance = 8;
    private int $tickDistance = 4;
    private GameMode $defaultGameMode = GameMode::SURVIVAL;

    private Difficulty $difficulty = Difficulty::NORMAL;

    private bool $keepInventory = false;

    private bool $pvp = true;

    private bool $allowCheats = false;

    private PacketRegistry $packetRegistry;
    private PacketTranslator $packetTranslator;
    private PacketBatch $packetBatch;

    private ?LoginAuthenticator $loginAuthenticator = null;

    private WorldManager $worldManager;

    private ResourcePackRegistry $resourcePacks;

    private CustomContent $customContent;

    private ?Lodestones $lodestones = null;

    private ?MapManager $mapManager = null;

    private BlockStateRegistry $blockStateRegistry;

    private BlockTranslator $blockTranslator;

    private ItemTypeDictionary $itemTypeDictionary;

    private ItemTranslator $itemTranslator;

    private CreativeContentPacket $creativeContent;
    private TrimDataPacket $trimData;

    private CraftingManager $craftingManager;

    private CraftingDataPacket $craftingData;

    private BiomeDefinitionListPacket $biomeDefinitions;

    private ActorIdentifierRegistry $actorIdentifiers;

    private StructureTemplates $structureTemplates;

    private GameTests $gameTests;

    /** @var list<SyncActorPropertyPacket> */
    private array $entityPropertySync;

    /** @var list<Item> the creative items in the order of the creative content */
    private array $creativeItems = [];

    private ?NetherNetTransport $transport = null;

    /** @var array<int, NetworkSession> keyed by transport session ID */
    private array $sessions = [];

    private PermissionManager $permissionManager;

    private OperatorList $operatorList;

    private AccessControl $accessControl;

    private PlayerDataStorage $playerDataStorage;

    private CommandMap $commandMap;

    private CommandEnum $playerNameSuggestions;

    private ConsoleCommandSender $consoleSender;

    private ?ConsoleReader $consoleReader = null;

    private PluginManager $pluginManager;

    protected static ?self $instance = null;

    public static function getInstance() : self{
        return self::$instance ?? throw new LogicException("The server has not been created yet");
    }

    public function __construct(string $dataPath){
        $this->dataPath = Path::canonicalize($dataPath);

        if(!Path::isAbsolute($this->dataPath) || !is_dir($this->dataPath)){
            throw new InvalidArgumentException("Server data path must be an existing absolute directory");
        }

        self::$instance = $this;

        $this->startTime = hrtime(true);

        $this->logger = new Logger(Path::join($this->dataPath, "server.log"));

        $this->properties = new Config(Path::join($this->dataPath, "server.properties"), Config::PROPERTIES, self::DEFAULT_PROPERTIES);

        $this->setMotd($this->properties->getString("server-name"));
        $this->logger->setDebug($this->properties->getBool("debug-logging"));

        $languageCode = $this->properties->getString("language");

        if(!Language::isAvailable($languageCode)){
            throw new UnexpectedValueException("language '{$languageCode}' is not available, use one of: " . implode(", ", array_keys(Language::getAvailable())));
        }

        $this->language = new Language($languageCode);

        $this->logger->info($this->language->translate("server.language", ["language" => $this->language->getName()]));

        $this->packetRegistry = new PacketRegistry();

        $this->packetTranslator = new PacketTranslator($this->packetRegistry);

        $this->packetBatch = new PacketBatch($this->packetTranslator);

        $this->blockStateRegistry = new BlockStateRegistry();

        $this->blockTranslator = new BlockTranslator();

        $this->itemTypeDictionary = new ItemTypeDictionary();
        $this->itemTranslator = new ItemTranslator($this->itemTypeDictionary, $this->blockStateRegistry, $this->blockTranslator);
        $this->creativeContent = $this->itemTranslator->buildCreativeContent(new CreativeInventory(), $this->creativeItems);
        $this->craftingManager = new CraftingManager();
        $this->craftingData = $this->itemTranslator->buildCraftingData($this->craftingManager);
        $this->biomeDefinitions = BiomeDefinitionAdapter::createDefinitionList();
        $this->actorIdentifiers = ActorIdentifierRegistry::loadVanilla();
        $this->structureTemplates = new StructureTemplates();
        $this->gameTests = new GameTests();
        $this->entityPropertySync = EntityPropertyAdapter::createSyncPackets();
        $this->trimData = TrimDataPacket::vanilla();

        $this->worldManager = new WorldManager(
            Path::join($this->dataPath, "worlds"),
            new GeneratorFactory($this->blockStateRegistry),
            $this->blockStateRegistry->getVersion(),
            $this->logger
        );

        $this->registerPackets();

        $this->permissionManager = new PermissionManager($this->updateCommands(...));
        $this->operatorList = new OperatorList(Path::join($this->dataPath, "ops.json"));
        $this->accessControl = new AccessControl(Path::join($this->dataPath, "access.json"));
        $this->playerDataStorage = new PlayerDataStorage(Path::join($this->dataPath, "players"));
        $this->registerPermissions();

        $this->commandMap = new SimpleCommandMap($this);
        $this->playerNameSuggestions = new CommandEnum("RaspberryXPlayerName", [], true);
        $this->consoleSender = new ConsoleCommandSender($this->logger, $this->permissionManager, $this->language);
        $this->registerCommands();

        $this->resourcePacks = new ResourcePackRegistry;
        $this->customContent = new CustomContent($this);
        $this->pluginManager = new PluginManager($this, Path::join($this->dataPath, "plugin_data"));
        $this->pluginManager->loadPlugins(Path::join($this->dataPath, "plugins"));
        $this->pluginManager->enablePlugins(PluginLoadOrder::STARTUP);
        $this->customContent->closeRegistration();

        $customItems = $this->customContent->getCreativeItems();

        if($customItems !== []){
            $this->creativeContent = $this->itemTranslator->buildCreativeContent(new CreativeInventory(), $this->creativeItems, $customItems);
        }
    }

    public function getPermissionManager() : PermissionManager{
        return $this->permissionManager;
    }

    public function getAccessControl() : AccessControl{
        return $this->accessControl;
    }

    public function getAdmissionDenial(AuthenticatedLogin $identity, ?string $ip) : ?string{
        $reason = $this->accessControl->getBanReason($identity->username, $identity->xuid, $ip);

        if($reason !== null){
            return $this->banMessage($reason);
        }

        if($this->accessControl->isEnabled() && !$this->operatorList->isOperator($identity->xuid) &&
            !($identity->xuid !== "" && $this->operatorList->isPending($identity->username)) &&
            !$this->accessControl->isAllowed($identity->username, $identity->xuid)){
            return $this->language->translate("disconnect.allowlist");
        }

        return null;
    }

    public function disconnectBannedPlayers() : void{
        foreach($this->sessions as $session){
            $identity = $session->getIdentity();

            if($identity !== null && $session->isConnected()){
                $reason = $this->accessControl->getBanReason($identity->username, $identity->xuid, $session->getRemoteIp());

                if($reason !== null){
                    $session->disconnect($this->banMessage($reason));
                }
            }
        }
    }

    private function banMessage(string $reason) : string{
        return $reason === "" ? $this->language->translate("disconnect.banned") : $this->language->translate("disconnect.banned.reason", ["reason" => $reason]);
    }

    public function getPlayerDataStorage() : PlayerDataStorage{
        return $this->playerDataStorage;
    }

    public function savePlayer(Player $player) : void{
        try{
            $this->playerDataStorage->save($player->getName(), $player->saveData(), $player->getXuid());
        }catch(Throwable $exception){
            $this->logger->error($this->language->translate("player.data.saveFailed", ["player" => $player->getName(), "reason" => $exception->getMessage()]));
        }
    }

    /**
     * @return int
     */
    public function savePlayers() : int{
        $players = $this->getInGamePlayers();

        foreach($players as $player){
            $this->savePlayer($player);
        }

        return count($players);
    }

    public function saveAll() : int{
        $this->mapManager?->save();
        $saved = $this->worldManager->saveAll();
        $this->savePlayers();

        return $saved;
    }

    public function getOperatorList() : OperatorList{
        return $this->operatorList;
    }

    public function getCommandMap() : CommandMap{
        return $this->commandMap;
    }

    public function getPluginCommand(string $name) : ?PluginCommand{
        $command = $this->commandMap->getCommand($name);
        return $command instanceof PluginCommand ? $command : null;
    }

    public function getCustomContent() : CustomContent{
        return $this->customContent;
    }

    public function getResourcePacks() : ResourcePackRegistry{
        return $this->resourcePacks;
    }

    public function getPluginManager() : PluginManager{
        return $this->pluginManager;
    }

    public function getConsoleSender() : ConsoleCommandSender{
        return $this->consoleSender;
    }

    /**
     * @param bool $sendFeedback
     */
    public function dispatchCommand(CommandSender $sender, string $commandLine, bool $sendFeedback = true) : CommandFeedback{
        $fromOperator = $sender === $this->consoleSender || ($sender instanceof Player && $sender->isOp());

        try{
            $feedback = $this->commandMap->dispatch($sender, $commandLine);
        }catch(Throwable $exception){
            $this->logger->error("Error while running \"{$commandLine}\": " . $exception::class . ": " . $exception->getMessage());
            $this->logger->debug($exception->getTraceAsString());

            $feedback = new CommandFeedback();
            $feedback->add(new Translation("commands.generic.exception"), false);
        }

        if($sendFeedback){
            $sender->sendCommandFeedback($feedback);
        }

        $announcement = $feedback->getOperatorAnnouncement();

        if($announcement !== null){
            [$consoleMessage, $operatorMessage] = $announcement;

            if(!$sender instanceof ConsoleCommandSender || !$sendFeedback){
                $this->consoleSender->sendMessage($consoleMessage);
            }

            foreach($this->getInGamePlayers() as $player){
                if($player !== $sender && $player->isOp()){
                    $player->sendMessage($operatorMessage);
                }
            }

            return $feedback;
        }

        if($sender instanceof Player || $sender === $this->consoleSender){
            $label = CommandWords::split(ltrim(trim($commandLine), "/"))[0] ?? "";

            if($this->commandMap->getCommand($label) !== null){
                $message = TextFormat::DARK_GRAY . "[{$sender->getName()}]" . TextFormat::RESET . " /" . TextFormat::clean($label);
                $this->logger->info($message);

                if($fromOperator && $feedback->getSuccessCount() > 0){
                    foreach($this->getInGamePlayers() as $player){
                        if($player->isOp()){
                            $player->sendMessage($message);
                        }
                    }
                }
            }
        }

        return $feedback;
    }

    /**
     * Sends every player their command list again, e.g. after a command was registered or its
     * arguments changed while players were online.
     */
    public function updateCommands() : void{
        foreach($this->getInGamePlayers() as $player){
            $player->getNetworkSession()->sendAvailableCommands();
        }
    }

    /**
     * Sends the new values to clients that have received this soft enum.
     */
    public function updateSoftEnum(CommandEnum $enum) : void{
        if(!$enum->isSoft()){
            throw new InvalidArgumentException("Enum \"{$enum->getName()}\" is not a soft enum");
        }

        $packet = UpdateSoftEnumPacket::create($enum->getName(), $enum->getValues(), UpdateSoftEnumPacket::TYPE_SET);

        foreach($this->getInGamePlayers() as $player){
            $player->getNetworkSession()->sendSoftEnumUpdate($packet);
        }
    }

    public function getPlayerNameSuggestions() : CommandEnum{
        return $this->playerNameSuggestions;
    }

    private function updatePlayerNameSuggestions() : void{
        $names = [];

        foreach($this->getInGamePlayers() as $player){
            $names[] = $player->getName();
        }

        $this->playerNameSuggestions->setValues($names);
        $this->updateSoftEnum($this->playerNameSuggestions);
    }

    public function getLogger() : Logger{
        return $this->logger;
    }

    public function getLanguage() : Language{
        return $this->language;
    }

    public function getBlockStateRegistry() : BlockStateRegistry{
        return $this->blockStateRegistry;
    }

    public function getBlockTranslator() : BlockTranslator{
        return $this->blockTranslator;
    }

    public function getItemTypeDictionary() : ItemTypeDictionary{
        return $this->itemTypeDictionary;
    }

    public function getItemTranslator() : ItemTranslator{
        return $this->itemTranslator;
    }

    public function getTrimData() : TrimDataPacket{
        return $this->trimData;
    }

    public function getCreativeContent() : CreativeContentPacket{
        return $this->creativeContent;
    }

    public function getCraftingManager() : CraftingManager{
        return $this->craftingManager;
    }

    public function getCraftingData() : CraftingDataPacket{
        return $this->craftingData;
    }

    public function getGameTests() : GameTests{
        return $this->gameTests;
    }

    public function getStructureTemplates() : StructureTemplates{
        return $this->structureTemplates;
    }

    public function getActorIdentifierRegistry() : ActorIdentifierRegistry{
        return $this->actorIdentifiers;
    }

    public function getBiomeDefinitions() : BiomeDefinitionListPacket{
        return $this->biomeDefinitions;
    }

    /**
     * @return list<SyncActorPropertyPacket>
     */
    public function getEntityPropertySync() : array{
        return $this->entityPropertySync;
    }

    public function getCreativeItem(int $networkId) : ?Item{
        $item = $this->creativeItems[$networkId - 1] ?? null;
        return $item === null ? null : clone $item;
    }

    public function getWorldManager() : WorldManager{
        return $this->worldManager;
    }

    public function getLodestones() : Lodestones{
        return $this->lodestones ??= new Lodestones(Path::join($this->dataPath, "lodestones.json"));
    }

    public function getMapManager() : MapManager{
        return $this->mapManager ??= new MapManager(Path::join($this->dataPath, "maps"), $this->blockStateRegistry);
    }

    public function getDataPath() : string{
        return $this->dataPath;
    }

    public function getPacketRegistry() : PacketRegistry{
        return $this->packetRegistry;
    }

    public function getPacketTranslator() : PacketTranslator{
        return $this->packetTranslator;
    }

    public function getPacketBatch() : PacketBatch{
        return $this->packetBatch;
    }

    public function getTransport() : NetherNetTransport{
        return $this->transport ?? throw new LogicException("The server is not running");
    }

    public function getLoginAuthenticator() : LoginAuthenticator{
        return $this->loginAuthenticator ?? throw new LogicException("The server is not running");
    }

    public function getServerName() : string{
        return $this->serverName;
    }

    public function getMotd() : string{
        return $this->motd;
    }

    public function setMotd(string $motd) : void{
        if(trim($motd) === "" || preg_match('//u', $motd) !== 1){
            throw new InvalidArgumentException("The MOTD must be nonempty UTF-8 text");
        }

        $this->motd = $motd;
        $this->transport?->setMotd($motd);
    }

    public function getMaxPlayers() : int{
        return $this->maxPlayers;
    }

    /**
     * The largest chunk radius sent to players, whatever they set in their own settings.
     */
    public function getViewDistance() : int{
        return $this->viewDistance;
    }

    /**
     * How far from a player, in chunks, blocks get random ticks: crops grow, leaves decay.
     */
    public function getTickDistance() : int{
        return $this->tickDistance;
    }

    public function getDefaultGameMode() : GameMode{
        return $this->defaultGameMode;
    }

    public function setDefaultGameMode(GameMode $mode) : void{
        $this->saveProperty("gamemode", $mode->getName());
        $this->defaultGameMode = $mode;
        $this->transport?->setGameType($mode->value);

        foreach($this->getInGamePlayers() as $player){
            $player->getNetworkSession()->syncDefaultGameMode($mode);
        }
    }

    public function getDifficulty() : Difficulty{
        return $this->difficulty;
    }

    public function setDifficulty(Difficulty|int $difficulty) : void{
        $difficulty = $difficulty instanceof Difficulty ? $difficulty : Difficulty::from($difficulty);
        $this->saveProperty("difficulty", $difficulty->getName());
        $this->difficulty = $difficulty;

        foreach($this->getInGamePlayers() as $player){
            $player->getNetworkSession()->syncWorldDifficulty($difficulty->value);
        }
    }

    private function saveProperty(string $name, string $value) : void{
        $previous = $this->properties->getString($name);
        $this->properties->set($name, $value);

        try{
            $this->properties->save();
        }catch(Throwable $error){
            $this->properties->set($name, $previous);
            throw $error;
        }
    }

    public function getAutoSave() : bool{
        return $this->autoSaveEnabled;
    }

    public function setAutoSave(bool $enabled) : void{
        $this->autoSaveEnabled = $enabled;

        if($enabled && $this->autoSaveTicks === 0){
            $this->autoSaveTicks = self::DEFAULT_PROPERTIES["auto-save-interval"] * self::TICKS_PER_SECOND;
        }
    }

    public function getUptime() : int{
        return (int) ((hrtime(true) - $this->startTime) / 1e9);
    }

    /**
     * Whether players keep their items when they die.
     */
    public function isKeepInventory() : bool{
        return $this->keepInventory;
    }

    /**
     * Whether players can hurt each other.
     */
    public function isPvpEnabled() : bool{
        return $this->pvp;
    }

    /**
     * Whether players may fly outside creative without being kicked, as modified clients do.
     */
    public function isCheatsAllowed() : bool{
        return $this->allowCheats;
    }

    /**
     * @return array<int, NetworkSession>
     */
    public function getSessions() : array{
        return $this->sessions;
    }

    public function getSessionByExactName(string $name) : ?NetworkSession{
        $key = mb_strtolower($name, "UTF-8");

        foreach($this->sessions as $session){
            $identity = $session->getIdentity();

            if($session->isConnected() && $identity !== null && mb_strtolower($identity->username, "UTF-8") === $key){
                return $session;
            }
        }

        return null;
    }

    public function getKnownPlayerXuid(string $name) : ?string{
        return $this->getSessionByExactName($name)?->getIdentity()?->xuid ?? $this->playerDataStorage->getKnownXuid($name);
    }

    /**
     * @return list<Player> players that are logged in (still joining or in game)
     */
    public function getOnlinePlayers() : array{
        $players = [];

        foreach($this->sessions as $session){
            $player = $session->getPlayer();

            if($player !== null && $session->isConnected()){
                $players[] = $player;
            }
        }

        return $players;
    }

    /**
     * @return list<Player> players that have finished joining and are in a world
     */
    public function getInGamePlayers() : array{
        $players = [];

        foreach($this->sessions as $session){
            $player = $session->getPlayer();

            if($player !== null && $session->getState() === NetworkSession::STATE_IN_GAME){
                $players[] = $player;
            }
        }

        return $players;
    }

    /**
     * Finds an in-game player by name, ignoring case. If nobody has that exact name, the player whose
     * name starts with it and is closest is returned, so "kick ste" finds Steve.
     */
    public function getPlayerByPrefix(string $name) : ?Player{
        $name = strtolower($name);
        $found = null;
        $closest = PHP_INT_MAX;

        foreach($this->getInGamePlayers() as $player){
            $playerName = strtolower($player->getName());

            if($playerName === $name){
                return $player;
            }

            if(str_starts_with($playerName, $name) && strlen($playerName) - strlen($name) < $closest){
                $found = $player;
                $closest = strlen($playerName) - strlen($name);
            }
        }

        return $found;
    }

    public function onPlayerJoin(Player $player) : void{
        $operators = $this->operatorList->getAll();

        if(isset($operators[$player->getXuid()]) && $operators[$player->getXuid()] !== $player->getName()){
            $this->operatorList->add($player->getXuid(), $player->getName());
        }

        $others = [];

        foreach($this->getInGamePlayers() as $other){
            if($other !== $player){
                $others[] = $other;
            }
        }

        $player->getNetworkSession()->sendPlayerListAdd([...$others, $player]);

        foreach($others as $other){
            $other->getNetworkSession()->sendPlayerListAdd([$player]);

            if($other->getWorld() === $player->getWorld()){
                $other->spawnTo($player);
                $player->spawnTo($other);
            }
        }

        $this->updatePlayerNameSuggestions();
        $player->getNetworkSession()->sendAvailableCommands();

        $event = new PlayerJoinEvent($player, new Translation("multiplayer.player.joined", [$player->getName()]));
        $event->call();
        $this->broadcastEventMessage($event->getJoinMessage(), TextFormat::YELLOW);

        if(ServerInfo::IS_DEVELOPMENT){
            $player->sendMessage(TextFormat::YELLOW . $this->language->translate("server.build.development"));
        }else{
            $this->updateChecker?->notifyPlayer($player);
        }
    }

    public function onPlayerQuit(Player $player, string $reason = "") : void{
        $event = new PlayerQuitEvent($player, new Translation("multiplayer.player.left", [$player->getName()]), $reason);
        $event->call();

        $player->moveUIItemsToInventory();
        $this->savePlayer($player);
        $player->despawnFromAll();
        $this->broadcastEventMessage($event->getQuitMessage(), TextFormat::YELLOW, $player);

        foreach($this->getInGamePlayers() as $other){
            if($other !== $player){
                $other->getNetworkSession()->sendPlayerListRemove([$player]);
            }
        }

        $this->updatePlayerNameSuggestions();
    }

    /**
     * @internal
     */
    public function onPlayerDeath(PlayerDeathEvent $event, string $cause, array $parameters) : void{
        $message = $event->getDeathMessage();

        if($message instanceof Translation && $message->getKey() === $cause && $message->getParams() === $parameters){
            $this->logger->info($this->language->translate($cause, ["player" => $parameters[0], "attacker" => $parameters[1] ?? ""]));
        }elseif($message !== null){
            $this->logger->info($message instanceof Translation ? $this->language->translateObject($message) : $message);
        }

        $this->broadcastEventMessage($message, "");
    }

    public function onPlayerChat(Player $player, string $message) : void{
        $event = new PlayerChatEvent($player, $message, $this->getInGamePlayers());
        $event->call();

        if($event->isCancelled()){
            return;
        }

        $line = $event->getLine();
        $this->logger->info($line);

        foreach($event->getRecipients() as $recipient){
            $recipient->sendMessage($line);
        }
    }

    private function broadcastEventMessage(Translation|string|null $message, string $color, ?Player $except = null) : void{
        if($message instanceof Translation){
            $this->broadcastTranslation($color . "%" . $message->getKey(), Translation::toClientParams($message->getParams(), $this->language), $except);
            return;
        }

        if($message === null){
            return;
        }

        foreach($this->getInGamePlayers() as $player){
            if($player !== $except){
                $player->sendMessage($message);
            }
        }
    }

    /**
     * Sends a plain message to every player in the game and returns how many got it.
     */
    public function broadcastMessage(string $message) : int{
        $players = $this->getInGamePlayers();

        foreach($players as $player){
            $player->sendMessage($message);
        }

        return count($players);
    }

    /**
     * Sends a message every client translates into its own language.
     *
     * @param list<string> $parameters
     * @param Player|null  $except     a player who should not get it (e.g. the one leaving)
     */
    public function broadcastTranslation(string $message, array $parameters = [], ?Player $except = null) : void{
        foreach($this->getInGamePlayers() as $player){
            if($player !== $except){
                $player->sendTranslation($message, $parameters);
            }
        }
    }

    public function broadcastAnnouncement(string $source, string $message) : void{
        $this->logger->info("[{$source}] {$message}");

        foreach($this->getInGamePlayers() as $player){
            $player->sendAnnouncement($source, $message);
        }
    }

    public function broadcastPopup(string $message) : void{
        foreach($this->getInGamePlayers() as $player){
            $player->sendPopup($message);
        }
    }

    public function broadcastTip(string $message) : void{
        foreach($this->getInGamePlayers() as $player){
            $player->sendTip($message);
        }
    }

    /**
     * @see Player::sendTitle()
     */
    public function broadcastTitle(string $title, string $subtitle = "", int $fadeIn = -1, int $stay = -1, int $fadeOut = -1) : void{
        foreach($this->getInGamePlayers() as $player){
            $player->sendTitle($title, $subtitle, $fadeIn, $stay, $fadeOut);
        }
    }

    public function broadcastToast(string $title, string $body) : void{
        foreach($this->getInGamePlayers() as $player){
            $player->sendToast($title, $body);
        }
    }

    /**
     * Sessions that passed login, including players still loading. Used for the max-players check.
     */
    public function getOnlinePlayerCount() : int{
        $count = 0;

        foreach($this->sessions as $session){
            if($session->getIdentity() !== null && $session->isConnected()){
                ++$count;
            }
        }

        return $count;
    }

    public function getCurrentTick() : int{
        return $this->currentTick;
    }

    public function getTicksPerSecond() : float{
        return $this->ticksPerSecond;
    }

    public function getTicksPerSecondAverage() : float{
        return $this->tickIntervals === [] ? $this->ticksPerSecond :
            min(self::TICKS_PER_SECOND, 1e9 * count($this->tickIntervals) / array_sum($this->tickIntervals));
    }

    /**
     * The latest completed tick's processing time in milliseconds.
     */
    public function getTickTime() : float{
        return $this->tickTime;
    }

    public function getTickTimeAverage() : float{
        return $this->tickTimes === [] ? 0.0 : array_sum($this->tickTimes) / count($this->tickTimes);
    }

    /**
     * The percentage of the tick budget used. Values can exceed 100 under load.
     */
    public function getTickUsage() : float{
        return $this->getTickTime() * self::TICKS_PER_SECOND / 10;
    }

    public function getTickUsageAverage() : float{
        return $this->getTickTimeAverage() * self::TICKS_PER_SECOND / 10;
    }

    public function isRunning() : bool{
        return $this->running;
    }

    private function registerPackets() : void{
        foreach([RequestNetworkSettingsPacket::class,
            NetworkSettingsPacket::class,
            NetworkStackLatencyPacket::class,
            LoginPacket::class,
            PlayStatusPacket::class,
            DisconnectPacket::class,
            ResourcePacksInfoPacket::class,
            ResourcePackStackPacket::class,
            ResourcePackClientResponsePacket::class,
            ClientCacheStatusPacket::class,
            ClientCacheBlobStatusPacket::class,
            ClientCacheMissResponsePacket::class,
            ResourcePackDataInfoPacket::class,
            ResourcePackChunkDataPacket::class,
            ResourcePackChunkRequestPacket::class,
            ResourcePacksReadyForValidationPacket::class,
            ServerboundPackSettingChangePacket::class,
            JigsawStructureDataPacket::class,
            StructureTemplateDataRequestPacket::class,
            CommandBlockUpdatePacket::class,
            StructureBlockUpdatePacket::class,
            StructureTemplateDataResponsePacket::class,
            GameTestRequestPacket::class,
            GameTestResultsPacket::class,
            VoxelShapesPacket::class,
            StartGamePacket::class,
            BiomeDefinitionListPacket::class,
            AvailableActorIdentifiersPacket::class,
            SyncActorPropertyPacket::class,
            SpawnExperienceOrbPacket::class,
            ItemRegistryPacket::class,
            RequestChunkRadiusPacket::class,
            ChunkRadiusUpdatedPacket::class,
            CreativeContentPacket::class,
            NetworkChunkPublisherUpdatePacket::class,
            LevelChunkPacket::class,
            SubChunkPacket::class,
            SubChunkRequestPacket::class,
            SetLocalPlayerAsInitializedPacket::class,
            PlayerAuthInputPacket::class,
            PlayerListPacket::class,
            PlayerSkinPacket::class,
            AddPlayerPacket::class,
            RemoveActorPacket::class,
            MoveActorAbsolutePacket::class,
            MoveActorDeltaPacket::class,
            ServerPlayerPostMovePositionPacket::class,
            TextPacket::class,
            PacketViolationWarningPacket::class,
            ServerboundDiagnosticsPacket::class,
            ClientMovementPredictionSyncPacket::class,
            SetTitlePacket::class,
            ToastRequestPacket::class,
            AwardAchievementPacket::class,
            ModalFormRequestPacket::class,
            NpcDialoguePacket::class,
            NpcRequestPacket::class,
            ModalFormResponsePacket::class,
            ClientboundCloseFormPacket::class,
            ClientboundDataDrivenUIShowScreenPacket::class,
            ClientboundDataDrivenUICloseScreenPacket::class,
            ClientboundDataDrivenUIReloadPacket::class,
            ServerboundDataDrivenScreenClosedPacket::class,
            ClientboundDataStorePacket::class,
            ServerboundDataStorePacket::class,
            ServerSettingsRequestPacket::class,
            ServerSettingsResponsePacket::class,
            SetHudPacket::class,
            LocatorBarPacket::class,
            PlayerLocationPacket::class,
            ShowCreditsPacket::class,
            ShowProfilePacket::class,
            ServerPresenceInfoPacket::class,
            ServerStoreInfoPacket::class,
            ShowStoreOfferPacket::class,
            CameraInstructionPacket::class,
            CameraPresetsPacket::class,
            CameraAimAssistPacket::class,
            CameraAimAssistPresetsPacket::class,
            CameraAimAssistActorPriorityPacket::class,
            CameraSplinePacket::class,
            ClientCameraAimAssistPacket::class,
            CameraShakePacket::class,
            GraphicsOverrideParameterPacket::class,
            OnScreenTextureAnimationPacket::class,
            ClientboundTextureShiftPacket::class,
            ClientboundDebugRendererPacket::class,
            PrimitiveShapesPacket::class,
            ClientboundControlSchemeSetPacket::class,
            UpdateClientInputLocksPacket::class,
            PlayerFogPacket::class,
            PlaySoundPacket::class,
            ClientboundUpdateSoundDataPacket::class,
            RecordStartedPacket::class,
            BossEventPacket::class,
            SetDisplayObjectivePacket::class,
            RemoveObjectivePacket::class,
            SetScorePacket::class,
            SetScoreboardIdentityPacket::class,
            AnvilDamagePacket::class,
            AvailableCommandsPacket::class,
            CommandRequestPacket::class,
            SettingsCommandPacket::class,
            ScriptMessagePacket::class,
            CommandOutputPacket::class,
            UpdateSoftEnumPacket::class,
            SetPlayerGameTypePacket::class,
            UpdatePlayerGameTypePacket::class,
            SetCommandsEnabledPacket::class,
            SimpleEventPacket::class,
            RequestPermissionsPacket::class,
            UpdateClientOptionsPacket::class,
            UpdateAbilitiesPacket::class,
            RequestAbilityPacket::class,
            UpdateAdventureSettingsPacket::class,
            UpdateAttributesPacket::class,
            SetActorDataPacket::class,
            ChangeMobPropertyPacket::class,
            PlayerUpdateEntityOverridesPacket::class,
            SetActorLinkPacket::class,
            MovePlayerPacket::class,
            RespawnPacket::class,
            SetHealthPacket::class,
            SetSpawnPositionPacket::class,
            ActorEventPacket::class,
            DeathInfoPacket::class,
            InventoryContentPacket::class,
            SetPlayerInventoryOptionsPacket::class,
            SetPlayerFurnaceOptionsPacket::class,
            InventorySlotPacket::class,
            MobEquipmentPacket::class,
            MobArmorEquipmentPacket::class,
            PlayerArmorDamagePacket::class,
            PlayerToggleArmorVisibilityRequestPacket::class,
            PlayerHotbarPacket::class,
            ContainerOpenPacket::class,
            UpdateEquipPacket::class,
            UpdateTradePacket::class,
            ContainerClosePacket::class,
            ServerboundCursorItemDragPacket::class,
            ClientboundMatchmakingStatePacket::class,
            ServerboundMatchmakingCancelPacket::class,
            PartyChangedPacket::class,
            SendPartyDestinationCookiePacket::class,
            PartyDestinationCookieResponsePacket::class,
            VirtualContainerClosePacket::class,
            VirtualContainerOpenPacket::class,
            ServerboundRequestOnlineMusicPlaybackPacket::class,
            ClientboundOnlineMusicPlaybackResponsePacket::class,
            ClientboundMusicPlaybackFailurePacket::class,
            ClientboundPlayAudioContentPacket::class,
            ServerboundRegisterAudioContentPacket::class,
            ClientboundStonecutterSetRecipePacket::class,
            ServerboundStonecutterSetRecipePacket::class,
            ContainerSetDataPacket::class,
            InteractPacket::class,
            ItemStackRequestPacket::class,
            ItemStackResponsePacket::class,
            InventoryTransactionPacket::class,
            PositionTrackingDBClientRequestPacket::class,
            PositionTrackingDBServerBroadcastPacket::class,
            AddItemActorPacket::class,
            AddPaintingPacket::class,
            TakeItemActorPacket::class,
            CraftingDataPacket::class,
            UnlockedRecipesPacket::class,
            UpdateBlockPacket::class,
            UpdateBlockSyncedPacket::class,
            UpdateSubChunkBlocksPacket::class,
            StopSoundPacket::class,
            LevelEventPacket::class,
            LevelSoundEventPacket::class,
            AnimatePacket::class,
            AnimateEntityPacket::class,
            EmotePacket::class,
            EmoteListPacket::class,
            PlayerActionPacket::class,
            LevelEventGenericPacket::class,
            BlockActorDataPacket::class,
            OpenSignPacket::class,
            BlockEventPacket::class,
            SpawnParticleEffectPacket::class,
            PlayerEnchantOptionsPacket::class,
            LecternUpdatePacket::class,
            BookEditPacket::class,
            ClientboundMapItemDataPacket::class,
            MapInfoRequestPacket::class,
            BlockPickRequestPacket::class,
            GuiDataPickItemPacket::class,
            ActorPickRequestPacket::class,
            PlayerToggleCrafterSlotRequestPacket::class,
            MobEffectPacket::class,
            AddActorPacket::class,
            SetActorMotionPacket::class,
            MotionPredictionHintsPacket::class,
            CorrectPlayerMovePredictionPacket::class,
            MovementEffectPacket::class,
            SetTimePacket::class,
            ServerStatsPacket::class,
            SyncWorldClocksPacket::class,
            ClientboundAttributeLayerSyncPacket::class,
            TrimDataPacket::class,
            TickingAreasLoadStatusPacket::class,
            SetDifficultyPacket::class,
            SetDefaultGameTypePacket::class,
            TransferPacket::class,
            GameRulesChangedPacket::class,
            PlayerStartItemCooldownPacket::class,
            CompletedUsingItemPacket::class,
            ChangeDimensionPacket::class,
            ServerboundLoadingScreenPacket::class
        ] as $packet){
            $this->packetRegistry->register($packet);
        }
    }

    private function registerPermissions() : void{
        $permissions = [];

        foreach([
            "help" => true,
            "list" => true,
            "tell" => true,
            "version" => true,
            "plugins" => true,
            "say" => "op",
            "kick" => "op",
            "ban" => "op",
            "ban-ip" => "op",
            "banlist" => "op",
            "pardon" => "op",
            "pardon-ip" => "op",
            "whitelist" => "op",
            "me" => true,
            "kill" => true,
            "kill.other" => "op",
            "defaultgamemode" => "op",
            "difficulty" => "op",
            "save-on" => "op",
            "save-off" => "op",
            "status" => "op",
            "seed" => "op",
            "gc" => "op",
            "dumpmemory" => "op",
            "particle" => "op",
            "transferserver" => "op",
            "title" => "op",
            "op" => "op",
            "deop" => "op",
            "gamemode" => "op",
            "teleport" => "op",
            "setworldspawn" => "op",
            "spawnpoint" => "op",
            "give" => "op",
            "summon" => "op",
            "clear" => "op",
            "effect" => "op",
            "save-all" => "op",
            "stop" => "op",
            "time" => "op",
            "daylock" => "op",
            "gamerule" => "op",
            "weather" => "op",
            "toggledownfall" => "op",
            "tickingarea" => "op",
            "enchant" => "op",
            "xp" => "op"
        ] as $command => $default){
            $permissions["raspberry.command.{$command}"] = [
                "description" => $this->language->translate("permission.command", ["command" => $command]),
                "default" => $default
            ];
        }

        $targetCommands = ["clear", "effect", "enchant", "gamemode", "give", "spawnpoint", "teleport", "title", "xp"];

        foreach($targetCommands as $command){
            $base = "raspberry.command." . $command;
            $permissions[$base]["children"] = [$base . ".self" => true, $base . ".other" => true];
            $permissions[$base . ".self"] = ["default" => false];
            $permissions[$base . ".other"] = ["default" => false];
        }

        foreach(["whitelist" => ["add", "disable", "enable", "list", "reload", "remove"], "time" => ["add", "query", "set", "start", "stop"]] as $command => $actions){
            $base = "raspberry.command." . $command;

            foreach($actions as $action){
                $permissions[$base]["children"][$base . "." . $action] = true;
                $permissions[$base . "." . $action] = ["default" => false];
            }
        }

        foreach(["user" => true, "operator" => "op", "console" => "console"] as $group => $default){
            $children = [];

            foreach($permissions as $permission => $properties){
                if($properties["default"] === $default){
                    $children[$permission] = true;
                }
            }

            $permissions["pocketmine.group.{$group}"] = ["default" => $default, "children" => $children];
        }

        $this->permissionManager->registerAll($permissions);
    }

    private function registerCommands() : void{
        $this->commandMap->registerAll("raspberryx", [
            new HelpCommand(),
            new ListCommand(),
            new SayCommand(),
            new TellCommand(),
            new KickCommand(),
            new BanCommand(),
            new BanIpCommand(),
            new BanListCommand(),
            new PardonCommand(),
            new PardonIpCommand(),
            new WhitelistCommand(),
            new MeCommand(),
            new KillCommand(),
            new DefaultGamemodeCommand(),
            new DifficultyCommand(),
            new SaveOnCommand(),
            new SaveOffCommand(),
            new StatusCommand(),
            new SeedCommand(),
            new GarbageCollectorCommand(),
            new DumpMemoryCommand(),
            new ParticleCommand(),
            new TransferServerCommand(),
            new TitleCommand(),
            new OpCommand(),
            new DeopCommand(),
            new GamemodeCommand(),
            new TeleportCommand(),
            new SetWorldSpawnCommand(),
            new SpawnpointCommand(),
            new GiveCommand(),
            new SummonCommand(),
            new ClearCommand(),
            new EffectCommand(),
            new EnchantCommand(),
            new SaveCommand(),
            new StopCommand(),
            new VersionCommand(),
            new PluginsCommand(),
            new TimeCommand(),
            new DaylockCommand(),
            new WeatherCommand(),
            new ToggleDownfallCommand(),
            new GameruleCommand(),
            new TickingareaCommand(),
            new XpCommand()
        ]);
    }

    public function start() : void{
        if($this->running){
            throw new LogicException("RaspberryX is already running");
        }

        $serverName = $this->properties->getString("server-name");
        $serverIp = $this->properties->getString("server-ip");
        $serverPort = $this->properties->getInt("server-port");
        $maxPlayers = $this->properties->getInt("max-players");
        $gameMode = GameMode::fromString($this->properties->getString("gamemode"));
        $difficulty = Difficulty::fromString($this->properties->getString("difficulty"));
        $viewDistance = $this->properties->getInt("view-distance");
        $tickDistance = $this->properties->getInt("tick-distance");
        $worldName = $this->properties->getString("world-name");
        $worldGenerator = $this->properties->getString("world-generator");
        $flatLayers = $this->properties->getString("flat-layers");
        $worldSeed = self::parseSeed($this->properties->getString("world-seed"));
        $spawnChunkRadius = $this->properties->getInt("spawn-chunk-radius");
        $autoSaveInterval = $this->properties->getInt("auto-save-interval");
        $keepInventory = $this->properties->getBool("keep-inventory");
        $pvp = $this->properties->getBool("pvp");
        $allowCheats = $this->properties->getBool("allow-cheats");

        if($serverName === ""){
            throw new UnexpectedValueException("server-name cannot be empty");
        }

        if(filter_var($serverIp, FILTER_VALIDATE_IP) === false){
            throw new UnexpectedValueException("server-ip must be a valid IPv4 or IPv6 address");
        }

        if($serverPort < 1 || $serverPort > 65535){
            throw new UnexpectedValueException("server-port must be between 1 and 65535");
        }

        if($maxPlayers < 1){
            throw new UnexpectedValueException("max-players must be at least 1");
        }

        if($gameMode === null){
            throw new UnexpectedValueException("gamemode must be survival, creative, adventure or spectator");
        }

        if($difficulty === null){
            throw new UnexpectedValueException("difficulty must be peaceful, easy, normal or hard");
        }

        if($viewDistance < 2 || $viewDistance > 32){
            throw new UnexpectedValueException("view-distance must be between 2 and 32 chunks");
        }

        if($tickDistance < 4 || $tickDistance > 12){
            throw new UnexpectedValueException("tick-distance must be between 4 and 12 chunks");
        }

        if(!WorldManager::isValidName($worldName)){
            throw new UnexpectedValueException("world-name must be 1-64 letters, digits, spaces, '_' or '-', starting with a letter or digit");
        }

        if($spawnChunkRadius < 0 || $spawnChunkRadius > 32){
            throw new UnexpectedValueException("spawn-chunk-radius must be between 0 and 32");
        }

        if($autoSaveInterval < 0){
            throw new UnexpectedValueException("auto-save-interval must be 0 (off) or a number of seconds");
        }

        $this->serverName = $serverName;
        $this->maxPlayers = $maxPlayers;
        $this->defaultGameMode = $gameMode;
        $this->difficulty = $difficulty;
        $this->viewDistance = $viewDistance;
        $this->tickDistance = $tickDistance;
        $this->keepInventory = $keepInventory;
        $this->pvp = $pvp;
        $this->allowCheats = $allowCheats;
        $this->autoSaveTicks = $autoSaveInterval * self::TICKS_PER_SECOND;

        $this->logger->info($this->language->translate("server.starting", [
            "version" => ProtocolInfo::MINECRAFT_VERSION,
            "protocol" => ProtocolInfo::CURRENT_PROTOCOL
        ]));

        $this->logger->info($this->language->translate("server.blocks", [
            "count" => $this->blockStateRegistry->getBlockCount(),
            "version" => $this->blockStateRegistry->getVersion()
        ]));

        $this->loadNative();
        $this->loadDefaultWorld($worldName, $worldGenerator, $flatLayers, $worldSeed, $spawnChunkRadius);
        $this->pluginManager->enablePlugins(PluginLoadOrder::POSTWORLD);

        $listenAddress = str_contains($serverIp, ":") ? "[{$serverIp}]:{$serverPort}" : "{$serverIp}:{$serverPort}";

        $this->registerSignalHandlers();

        $identity = new NetherNetIdentity(Path::join($this->dataPath, "data", "server-identity.pem"));

        $this->loginAuthenticator = new LoginAuthenticator($identity->getTrustedKeys());

        $this->transport = new NetherNetTransport(
            identity: $identity,

            serverInfo: [
                "name" => $this->motd,
                "protocol" => ProtocolInfo::CURRENT_PROTOCOL,
                "version" => ProtocolInfo::MINECRAFT_VERSION_NETWORK,
                "level" => $worldName,
                "players" => 0,
                "maxPlayers" => $maxPlayers,
                "gameType" => $gameMode->value
            ],

            onPayload: function(int $sessionId, string $payload, bool $reliable, stdClass $claims) : void{
                $session = $this->sessions[$sessionId] ??= new NetworkSession($this, $sessionId, $claims,
                    AccessControl::ipFromEndpoint($this->transport?->getRemoteAddress($sessionId)));
                $session->handlePayload($payload, $reliable);
            },

            logger: $this->logger,

            onClose: function(int $sessionId, string $reason) : void{
                $session = $this->sessions[$sessionId] ?? null;

                if($session === null){
                    return;
                }

                unset($this->sessions[$sessionId]);
                $session->onClose($reason);
            }
        );

        $this->running = true;
        $failure = null;

        try{
            $this->logger->info($this->language->translate("server.opening", ["address" => $listenAddress]));

            $this->transport->start($listenAddress);

            $this->logger->info($this->language->translate("server.software", ["name" => ServerInfo::NAME, "version" => ServerInfo::VERSION]));
            $this->logger->info($this->language->translate("server.license", ["name" => ServerInfo::NAME, "license" => ServerInfo::LICENSE]));
            $this->logger->info($this->language->translate("server.done", ["time" => sprintf("%.3f", (hrtime(true) - $this->startTime) / 1e9)]));
            ServerInfo::isDevelopmentBuild();

            $this->consoleReader = new ConsoleReader($this->logger, function(string $line) : void{
                $event = new ServerCommandEvent($this->consoleSender, $line);
                $event->call();

                if(!$event->isCancelled()){
                    $this->dispatchCommand($this->consoleSender, $event->getCommand());
                }
            });

            $this->consoleReader->start();

            $this->runLoop();
        }catch(Throwable $exception){
            $failure = $exception;
            throw $exception;
        }finally{
            $this->running = false;

            try{
                $this->consoleReader?->close();
                $this->pluginManager->disablePlugins();
                $this->disconnectAll();
                $this->transport->shutdown();
                $this->shutdown();
            }catch(Throwable $exception){
                if($failure === null){
                    throw $exception;
                }

                $this->logger->error("Server shutdown failed: " . $exception->getMessage());
            }
        }
    }

    private function loadDefaultWorld(string $worldName, string $generatorName, string $generatorSettings, int $seed, int $spawnChunkRadius) : void{
        if($this->worldManager->hasDefaultWorld()){
            return;
        }

        $this->worldManager->importWorld($worldName, Path::join($this->dataPath, "bin", "chunker-cli.jar"));

        if($this->worldManager->worldExists($worldName)){
            $world = $this->worldManager->loadWorld($worldName);

            $this->logger->info($this->language->translate("server.world.loading", ["world" => $world->getName(), "generator" => $world->getGenerator()->getName()]));
        }else{
            try{
                $world = $this->worldManager->createWorld($worldName, $generatorName, $generatorSettings, $seed);
            }catch(InvalidArgumentException $exception){
                throw new UnexpectedValueException("Invalid world settings in server.properties: " . $exception->getMessage(), 0, $exception);
            }

            $this->logger->info($this->language->translate("server.world.creating", ["world" => $world->getName(), "generator" => $world->getGenerator()->getName()]));
        }

        $this->worldManager->setDefaultWorld($world);

        $start = hrtime(true);
        $spawn = $world->getSpawnPosition();
        $result = $world->loadChunksAround($spawn->getFloorX() >> 4, $spawn->getFloorZ() >> 4, $spawnChunkRadius);

        if($result["generated"] > 0){
            $world->save();
        }

        $this->logger->info($this->language->translate("server.world.spawn", [
            "loaded" => $result["loaded"],
            "generated" => $result["generated"],
            "time" => sprintf("%.1f", (hrtime(true) - $start) / 1e6)
        ]));
    }

    /**
     * A seed from server.properties: a number as it is, other text through Java's string hash
     * like vanilla does it, nothing for a random one.
     */
    private static function parseSeed(string $seed) : int{
        $seed = trim($seed);

        if($seed === ""){
            return random_int(PHP_INT_MIN, PHP_INT_MAX);
        }

        if(preg_match('/^([+-]?)0*(\d{1,19})$/D', $seed, $match) === 1){
            $limit = $match[1] === "-" ? "9223372036854775808" : "9223372036854775807";

            if(strlen($match[2]) < 19 || strcmp($match[2], $limit) <= 0){
                return $match[1] === "-" ? ($match[2] === "9223372036854775808" ? PHP_INT_MIN : -(int) $match[2]) : (int) $match[2];
            }
        }

        $hash = 0;

        foreach(preg_split('//u', $seed, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $character){
            $code = self::codePoint($character);

            foreach($code > 0xffff ? [0xd800 + (($code - 0x10000) >> 10), 0xdc00 + (($code - 0x10000) & 0x3ff)] : [$code] as $unit){
                $hash = ($hash * 31 + $unit) & 0xffffffff;
            }
        }

        return $hash >= 0x80000000 ? $hash - 0x100000000 : $hash;
    }

    private static function codePoint(string $character) : int{
        $bytes = array_values(unpack("C*", $character));

        return match(count($bytes)){
            1 => $bytes[0],
            2 => (($bytes[0] & 0x1f) << 6) | ($bytes[1] & 0x3f),
            3 => (($bytes[0] & 0x0f) << 12) | (($bytes[1] & 0x3f) << 6) | ($bytes[2] & 0x3f),
            default => (($bytes[0] & 0x07) << 18) | (($bytes[1] & 0x3f) << 12) | (($bytes[2] & 0x3f) << 6) | ($bytes[3] & 0x3f)
        };
    }

    /**
     * @return int number of chunks written
     */
    private function saveWorlds(bool $close) : int{
        $start = hrtime(true);
        $this->mapManager?->save();
        $saved = $close ? $this->worldManager->close() : $this->worldManager->saveAll();

        $message = $this->language->translate("server.saved", ["count" => $saved, "time" => sprintf("%.1f", (hrtime(true) - $start) / 1e6)]);

        if($close){
            $this->logger->info($message);
        }else{
            $this->logger->debug($message);
        }

        return $saved;
    }

    public function stop() : void{
        $this->running = false;

        Loop::stop();
    }

    private function runLoop() : void{
        $loop = Loop::get();
        $failure = null;

        $networkTimer = $loop->addPeriodicTimer(
            0.01,
            function() use (&$failure, $loop) : void{
                if(!$this->running){
                    $loop->stop();
                    return;
                }

                try{
                    $this->transport?->poll();
                    Native::poll();
                    $this->flushSessions();
                }catch(Throwable $exception){
                    $failure = $exception;
                    $this->stop();
                }
            }
        );

        $tickTimer = $loop->addPeriodicTimer(1 / self::TICKS_PER_SECOND, function() use (&$failure) : void{
            if(!$this->running){
                return;
            }

            try{
                $this->tick();
            }catch(Throwable $exception){
                $failure = $exception;
                $this->stop();
            }
        }
        );

        try{
            if(!ServerInfo::IS_DEVELOPMENT){
                $this->updateChecker = new UpdateChecker($this);
                $this->updateChecker->check();
            }

            $loop->run();
        }finally{
            $loop->cancelTimer($networkTimer);
            $loop->cancelTimer($tickTimer);
            $this->updateChecker?->cancel();
            $this->updateChecker = null;
        }

        if($failure !== null){
            throw $failure;
        }
    }

    private function tick() : void{
        $startedAt = hrtime(true);
        ++$this->currentTick;
        Native::poll();

        $now = hrtime(true);

        foreach($this->sessions as $session){
            $session->tick($this->currentTick, $now);
        }

        foreach($this->worldManager->getWorlds() as $world){
            $world->tick($this->currentTick);
        }

        if($this->currentTick % MapManager::UPDATE_TICKS === 0){
            $players = $this->getInGamePlayers();
            if($players !== []){
                $this->getMapManager()->tick($players, $this->currentTick);
            }
        }

        $this->pluginManager->tick($this->currentTick);

        if($this->autoSaveEnabled && $this->autoSaveTicks > 0 && $this->currentTick % $this->autoSaveTicks === 0){
            $this->saveWorlds(false);
            $this->savePlayers();
        }

        $this->flushSessions();
        $this->recordTick($startedAt, hrtime(true));
    }

    private function recordTick(int $startedAt, int $finishedAt) : void{
        $duration = $finishedAt - $startedAt;
        $interval = $this->lastTickStartedAt === null ?
            max((int) (1e9 / self::TICKS_PER_SECOND), $duration) : max(1, $startedAt - $this->lastTickStartedAt);
        $this->lastTickStartedAt = $startedAt;
        $this->ticksPerSecond = min(self::TICKS_PER_SECOND, 1e9 / $interval);
        $this->tickTime = $duration / 1e6;

        $sample = $this->currentTick % self::TICK_SAMPLES;
        $this->tickIntervals[$sample] = $interval;
        $this->tickTimes[$sample] = $this->tickTime;
    }

    private function flushSessions() : void{
        foreach($this->sessions as $session){
            $session->flush();
        }
    }

    private function disconnectAll() : void{
        $this->savePlayers();

        if($this->sessions === []){
            return;
        }

        $message = $this->language->translate("disconnect.serverStopped");

        foreach($this->sessions as $session){
            $session->disconnect($message);
        }

        try{
            $this->transport?->poll();
        }catch(Throwable){
            //shutting down anyway
        }
    }

    /**
     * The native library holds the chunks and does the heavy work on threads of its own, the
     * server cannot run without it.
     */
    private function loadNative() : void{
        if(!Native::load(Path::join($this->dataPath, "bin", "native", Native::getLibraryName()))){
            throw new RuntimeException($this->language->translate("server.native.missing", ["reason" => (string) Native::getError()]));
        }

        $this->logger->info($this->language->translate("server.native.loaded"));
    }

    private function registerSignalHandlers() : void{
        //Windows has no pcntl: without this, Ctrl+C kills PHP before the server can shut down
        if(function_exists("sapi_windows_set_ctrl_handler")){
            sapi_windows_set_ctrl_handler(function(int $event) : void{
                $this->stop();
            });

            return;
        }

        if(!function_exists("pcntl_async_signals") || !function_exists("pcntl_signal")){
            return;
        }

        pcntl_async_signals(true);

        pcntl_signal(SIGINT, function(int $signal) : void{
            $this->stop();
        });

        pcntl_signal(SIGTERM, function(int $signal) : void{
            $this->stop();
        });
    }

    private function shutdown() : void{
        $this->logger->info($this->language->translate("server.stopping"));
        $this->logger->info($this->language->translate("server.saving"));
        $this->saveWorlds(true);
        $this->logger->info($this->language->translate("server.stopped"));
        $this->logger->close();
    }
}