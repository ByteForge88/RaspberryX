<?php

declare(strict_types=1);

namespace raspberry\network\mcpe;

use raspberry\block\entity\ItemFrame;
use raspberry\block\entity\Jukebox;

use raspberry\gametest\GameTestRun;

use raspberry\native\Native;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\mcpe\protocol\ChunkRadiusUpdatedPacket;
use raspberry\network\mcpe\protocol\BlockActorDataPacket;
use raspberry\block\BlockIds;
use raspberry\block\entity\CommandBlock;
use raspberry\block\entity\CommandBlockMode;
use raspberry\block\entity\StructureBlock;
use raspberry\network\mcpe\protocol\ContainerClosePacket;
use raspberry\network\mcpe\protocol\ServerboundCursorItemDragPacket;
use raspberry\network\mcpe\protocol\ServerboundMatchmakingCancelPacket;
use raspberry\network\mcpe\protocol\PartyChangedPacket;
use raspberry\network\mcpe\protocol\PartyDestinationCookieResponsePacket;
use raspberry\network\mcpe\protocol\ServerboundRequestOnlineMusicPlaybackPacket;
use raspberry\network\mcpe\protocol\ServerboundRegisterAudioContentPacket;
use raspberry\network\mcpe\protocol\VirtualContainerClosePacket;
use raspberry\network\mcpe\protocol\ContainerOpenPacket;
use raspberry\network\mcpe\protocol\InteractPacket;
use raspberry\network\mcpe\protocol\PacketBatch;
use raspberry\network\mcpe\protocol\LecternUpdatePacket;
use raspberry\network\mcpe\protocol\BookEditPacket;
use raspberry\network\mcpe\protocol\MapInfoRequestPacket;
use raspberry\network\mcpe\protocol\BlockPickRequestPacket;
use raspberry\network\mcpe\protocol\ActorPickRequestPacket;
use raspberry\network\mcpe\protocol\PlayerToggleCrafterSlotRequestPacket;
use raspberry\network\mcpe\protocol\InventoryContentPacket;
use raspberry\network\mcpe\protocol\SetPlayerInventoryOptionsPacket;
use raspberry\network\mcpe\protocol\SetPlayerFurnaceOptionsPacket;
use raspberry\network\mcpe\protocol\ItemStackRequestPacket;
use raspberry\network\mcpe\protocol\InventoryTransactionPacket;
use raspberry\network\mcpe\protocol\NpcDialoguePacket;
use raspberry\network\mcpe\protocol\NpcRequestPacket;
use raspberry\network\mcpe\protocol\PositionTrackingDBClientRequestPacket;
use raspberry\network\mcpe\protocol\AddActorPacket;
use raspberry\network\mcpe\protocol\AnimatePacket;
use raspberry\network\mcpe\protocol\AddItemActorPacket;
use raspberry\network\mcpe\protocol\AddPaintingPacket;
use raspberry\network\mcpe\protocol\MobArmorEquipmentPacket;
use raspberry\network\mcpe\protocol\PlayerToggleArmorVisibilityRequestPacket;
use raspberry\network\mcpe\protocol\MobEffectPacket;
use raspberry\network\mcpe\protocol\MobEquipmentPacket;
use raspberry\network\mcpe\protocol\DisconnectPacket;
use raspberry\network\mcpe\protocol\EmotePacket;
use raspberry\network\mcpe\protocol\EmoteListPacket;
use raspberry\network\mcpe\protocol\ItemRegistryPacket;
use raspberry\network\mcpe\protocol\JigsawStructureDataPacket;
use raspberry\network\mcpe\protocol\StructureTemplateDataRequestPacket;
use raspberry\network\mcpe\protocol\CommandBlockUpdatePacket;
use raspberry\network\mcpe\protocol\StructureBlockUpdatePacket;
use raspberry\network\mcpe\protocol\GameTestRequestPacket;
use raspberry\network\mcpe\protocol\types\StructureTemplateRequestOperation;
use raspberry\network\mcpe\protocol\types\StructureTemplateResponseType;
use raspberry\network\mcpe\protocol\LoginPacket;
use raspberry\network\mcpe\protocol\NetworkChunkPublisherUpdatePacket;
use raspberry\network\mcpe\protocol\NetworkSettingsPacket;
use raspberry\network\mcpe\protocol\NetworkStackLatencyPacket;
use raspberry\network\mcpe\protocol\Packet;
use raspberry\network\mcpe\protocol\PlayerAuthInputPacket;
use raspberry\network\mcpe\protocol\PlayerActionPacket;
use raspberry\network\mcpe\protocol\ShowCreditsPacket;
use raspberry\network\mcpe\protocol\PlayerHotbarPacket;
use raspberry\network\mcpe\protocol\UpdateBlockPacket;
use raspberry\network\mcpe\protocol\UpdateSubChunkBlocksPacket;
use raspberry\network\mcpe\protocol\types\block\BlockChangeEntry;
use raspberry\network\mcpe\protocol\PlayStatusPacket;
use raspberry\network\mcpe\protocol\ProtocolInfo;
use raspberry\network\mcpe\protocol\ProtocolPacketIds;
use raspberry\network\mcpe\protocol\RequestChunkRadiusPacket;
use raspberry\network\mcpe\protocol\RequestNetworkSettingsPacket;
use raspberry\network\mcpe\protocol\ResourcePackClientResponsePacket;
use raspberry\network\mcpe\protocol\ClientCacheStatusPacket;
use raspberry\network\mcpe\protocol\ClientCacheBlobStatusPacket;
use raspberry\network\mcpe\protocol\SubChunkPacket;
use raspberry\network\mcpe\protocol\SubChunkRequestPacket;
use raspberry\network\mcpe\protocol\types\SubChunkEntry;
use raspberry\network\mcpe\protocol\types\SubChunkResult;
use raspberry\network\mcpe\protocol\ResourcePackChunkRequestPacket;
use raspberry\network\mcpe\protocol\ResourcePacksReadyForValidationPacket;
use raspberry\network\mcpe\protocol\SetHealthPacket;
use raspberry\network\mcpe\protocol\SetLocalPlayerAsInitializedPacket;
use raspberry\network\mcpe\protocol\StartGamePacket;
use raspberry\network\mcpe\protocol\ChangeDimensionPacket;
use raspberry\network\mcpe\protocol\ClientCameraAimAssistPacket;
use raspberry\network\mcpe\protocol\ServerboundLoadingScreenPacket;
use raspberry\network\mcpe\protocol\ServerboundStonecutterSetRecipePacket;
use raspberry\network\mcpe\protocol\LevelEventPacket;
use raspberry\network\mcpe\protocol\SetTimePacket;
use raspberry\network\mcpe\protocol\SyncWorldClocksPacket;
use raspberry\network\mcpe\protocol\TickingAreasLoadStatusPacket;
use raspberry\network\mcpe\protocol\VoxelShapesPacket;
use raspberry\network\mcpe\protocol\AddPlayerPacket;
use raspberry\network\mcpe\protocol\MoveActorAbsolutePacket;
use raspberry\network\mcpe\protocol\ServerPlayerPostMovePositionPacket;
use raspberry\network\mcpe\protocol\PlayerListPacket;
use raspberry\network\mcpe\protocol\PlayerSkinPacket;
use raspberry\network\mcpe\protocol\ServerboundPackSettingChangePacket;
use raspberry\network\mcpe\protocol\RemoveActorPacket;
use raspberry\network\mcpe\protocol\TextPacket;
use raspberry\network\mcpe\protocol\PacketViolationWarningPacket;
use raspberry\network\mcpe\protocol\ServerboundDiagnosticsPacket;
use raspberry\network\mcpe\protocol\ClientMovementPredictionSyncPacket;
use raspberry\network\mcpe\protocol\CommandOutputPacket;
use raspberry\network\mcpe\protocol\CommandRequestPacket;
use raspberry\network\mcpe\protocol\SettingsCommandPacket;
use raspberry\network\mcpe\protocol\ScriptMessagePacket;
use raspberry\network\mcpe\protocol\UpdatePlayerGameTypePacket;
use raspberry\network\mcpe\protocol\SetCommandsEnabledPacket;
use raspberry\network\mcpe\protocol\SimpleEventPacket;
use raspberry\network\mcpe\protocol\RequestPermissionsPacket;
use raspberry\network\mcpe\protocol\UpdateClientOptionsPacket;
use raspberry\network\mcpe\protocol\SetActorDataPacket;
use raspberry\network\mcpe\protocol\ActorEventPacket;
use raspberry\network\mcpe\protocol\AnvilDamagePacket;
use raspberry\network\mcpe\protocol\BossEventPacket;
use raspberry\network\mcpe\protocol\ModalFormResponsePacket;
use raspberry\network\mcpe\protocol\ServerboundDataDrivenScreenClosedPacket;
use raspberry\network\mcpe\protocol\ServerboundDataStorePacket;
use raspberry\network\mcpe\protocol\ServerSettingsRequestPacket;
use raspberry\network\mcpe\protocol\DeathInfoPacket;
use raspberry\network\mcpe\protocol\MovePlayerPacket;
use raspberry\network\mcpe\protocol\CorrectPlayerMovePredictionPacket;
use raspberry\network\mcpe\protocol\RespawnPacket;
use raspberry\network\mcpe\protocol\SetSpawnPositionPacket;
use raspberry\network\mcpe\protocol\SetDefaultGameTypePacket;
use raspberry\network\mcpe\protocol\SetDifficultyPacket;
use raspberry\network\mcpe\protocol\TransferPacket;
use raspberry\network\mcpe\protocol\UpdateAbilitiesPacket;
use raspberry\network\mcpe\protocol\RequestAbilityPacket;
use raspberry\network\mcpe\protocol\UpdateAdventureSettingsPacket;
use raspberry\network\mcpe\protocol\UpdateAttributesPacket;
use raspberry\network\mcpe\protocol\UpdateSoftEnumPacket;
use raspberry\network\mcpe\protocol\types\AbilityData;
use raspberry\network\mcpe\protocol\types\BedrockPermissionLevel;
use raspberry\network\mcpe\protocol\types\SimpleEventType;
use raspberry\network\mcpe\protocol\types\AbilityLayer;
use raspberry\network\mcpe\protocol\types\Attribute;
use raspberry\network\mcpe\protocol\types\EntityMetadata;
use raspberry\network\mcpe\protocol\types\LevelEvent;
use raspberry\network\mcpe\protocol\types\ItemInstance;
use raspberry\network\mcpe\protocol\types\inventory\CursorItemDragState;
use raspberry\network\mcpe\protocol\types\PlayerListEntry;
use raspberry\network\mcpe\protocol\types\WorldClock;
use raspberry\network\mcpe\protocol\types\WorldClockOperation;
use raspberry\network\mcpe\protocol\types\PlayerBlockAction;
use raspberry\network\mcpe\protocol\types\inventory\ContainerIds;
use raspberry\network\mcpe\protocol\types\inventory\TransactionAction;
use raspberry\network\mcpe\protocol\types\inventory\UseItemData;
use raspberry\network\mcpe\protocol\types\inventory\UseItemOnEntityData;
use raspberry\network\mcpe\protocol\types\command\CommandOriginData;
use raspberry\network\mcpe\protocol\types\command\CommandOutputMessage;
use raspberry\network\mcpe\auth\AuthenticatedLogin;
use raspberry\network\mcpe\compression\PacketCompression;
use raspberry\network\mcpe\resourcepack\ResourcePackNegotiation;
use raspberry\network\mcpe\resourcepack\ResourcePack;
use raspberry\network\mcpe\convert\BlockDefinitions;
use raspberry\network\mcpe\convert\SkinAdapter;
use raspberry\network\mcpe\convert\CommandDataAdapter;

use raspberry\block\BlockState;

use raspberry\command\CommandFeedback;

use raspberry\entity\Entity;
use raspberry\entity\CargoCarrier;
use raspberry\entity\EntityProperties;
use raspberry\entity\Human;
use raspberry\entity\Mob;
use raspberry\entity\Vehicle;
use raspberry\entity\Rideable;
use raspberry\entity\effect\EffectInstance;
use raspberry\entity\object\AreaEffectCloud;
use raspberry\entity\object\Boat;
use raspberry\entity\object\ItemEntity;
use raspberry\entity\object\LeashKnot;
use raspberry\entity\object\NPC;
use raspberry\entity\object\Minecart;
use raspberry\entity\object\ThrownPotion;
use raspberry\entity\object\FallingBlock;
use raspberry\entity\object\LightningBolt;
use raspberry\entity\object\PrimedTNT;
use raspberry\entity\object\ExperienceOrb;
use raspberry\entity\object\Painting;
use raspberry\entity\projectile\FireworkRocket;
use raspberry\entity\projectile\Projectile;

use raspberry\inventory\FurnaceOptions;
use raspberry\inventory\PlayerInventory;

use raspberry\item\Item;
use raspberry\item\ItemIds;
use raspberry\item\Potion;

use raspberry\lang\Translation;

use raspberry\event\player\PlayerCommandEvent;
use raspberry\event\player\PlayerCommandBlockUpdateEvent;
use raspberry\event\player\PlayerMountInventoryRequestEvent;
use raspberry\event\player\PlayerStructureBlockUpdateEvent;
use raspberry\event\player\PlayerStructureTemplateRequestEvent;
use raspberry\event\player\PlayerCommandToggleRequestEvent;
use raspberry\event\player\PlayerPermissionChangeRequestEvent;
use raspberry\event\player\PlayerArmorVisibilityChangeEvent;
use raspberry\event\player\PlayerResourcePackSettingChangeEvent;
use raspberry\event\player\PlayerSkinChangeEvent;
use raspberry\event\player\PlayerDropItemEvent;
use raspberry\event\player\PlayerInteractEntityEvent;
use raspberry\event\player\PlayerItemHeldEvent;
use raspberry\event\player\PlayerLoginEvent;
use raspberry\event\player\PlayerMoveEvent;
use raspberry\event\player\PlayerNpcDialogueResponseEvent;
use raspberry\event\player\PlayerPreLoginEvent;
use raspberry\event\player\PlayerScriptMessageEvent;
use raspberry\event\player\PlayerAudioContentRegistrationEvent;
use raspberry\event\player\PlayerClientDiagnosticsEvent;
use raspberry\event\player\PlayerMovementPredictionSyncEvent;
use raspberry\event\server\DataPacketReceiveEvent;
use raspberry\event\server\DataPacketSendEvent;

use InvalidArgumentException;

use raspberry\math\Facing;
use raspberry\math\Vector3;

use raspberry\player\GameMode;
use raspberry\player\BlockBreaker;
use raspberry\player\GraphicsMode;
use raspberry\player\LocatorBar;
use raspberry\player\Achievements;
use raspberry\player\Player;
use raspberry\player\MovementCheck;

use raspberry\Server;

use raspberry\nbt\NbtException;

use raspberry\world\Chunk;
use raspberry\world\Difficulty;
use raspberry\world\Dimension;
use raspberry\world\World;
use raspberry\world\Position;
use raspberry\world\generator\GeneratorFactory;

use SplQueue;
use stdClass;
use Throwable;
use UnexpectedValueException;

use function array_chunk;
use function array_find;
use function array_shift;
use function ceil;
use function count;
use function hrtime;
use function intdiv;
use function is_bool;
use function is_finite;
use function is_float;
use function json_encode;
use function ltrim;
use function is_string;
use function max;
use function min;
use function sprintf;
use function mb_strtolower;
use function strlen;
use function substr;
use function usort;
use function preg_match_all;
use function preg_replace;
use function random_int;
use function round;
use function trim;

use const JSON_INVALID_UTF8_SUBSTITUTE;

class NetworkSession{

    public const int STATE_NETWORK_SETTINGS = 0;

    public const int STATE_LOGIN = 1;

    public const int STATE_RESOURCE_PACKS = 2;

    /** StartGame sent, waiting for RequestChunkRadius */
    public const int STATE_SPAWNING = 3;

    /** PLAYER_SPAWN sent, waiting for the client to finish loading */
    public const int STATE_LOADING = 4;

    public const int STATE_IN_GAME = 5;

    public const int STATE_DISCONNECTING = 6;

    public const int STATE_CLOSED = 7;

    public const int COMPRESSION_THRESHOLD = 256;

    /** longest chat message accepted, in characters (the vanilla client allows about this much) */
    public const int CHAT_MAX_LENGTH = 512;

    /** how long to wait for a client to arrive after a teleport before sending it again (5 seconds) */
    private const int TELEPORT_RESEND_TICKS = 100;

    private const int MOVEMENT_REWIND_HISTORY_TICKS = 40;

    /** chunks being encoded for this client at once */
    private const int CHUNKS_IN_FLIGHT = 16;

    /** how long a dimension change's loading screen can last before the server stops waiting for it (30 seconds) */
    private const int LOADING_SCREEN_TIMEOUT = 600;

    /** ticks to wait after a DisconnectPacket before closing, so the message reaches the client */
    private const int DISCONNECT_DELAY_TICKS = 10;

    private const int LATENCY_PROBE_TICKS = 100;

    private const int LATENCY_TIMEOUT_NS = 5_000_000_000;

    private Server $server;

    private int $id;

    private stdClass $signalingClaims;

    private int $state = self::STATE_NETWORK_SETTINGS;

    private PacketCompression $compression;
    private ChunkBlobCache $chunkBlobs;
    private bool $clientChunkCacheSupported = false;
    private bool $clientChunkCacheEnabled = true;

    /** name for log messages, the verified username once logged in */
    private ?string $displayName = null;

    private ?AuthenticatedLogin $identity = null;

    private ?ResourcePackNegotiation $resourcePacks = null;

    private ?GameTestRun $gameTestRun = null;

    /**
     * @var array<string, ResourcePack>
     */
    private array $appliedResourcePacks = [];

    private bool $resourcePacksRequired = false;

    private bool $resourcePacksReadyReported = false;

    private ?int $latencyTimestamp = null;
    private int $latencySentAt = 0;
    private ?int $latencyMs = null;

    private ?Player $player = null;

    /** @var array<string, true> */
    private array $commandSoftEnums = [];

    private ?InventoryManager $inventoryManager = null;

    private ?ItemStackRequestHandler $itemStackRequestHandler = null;

    /** @var array<int, true> */
    private array $lodestoneTrackingIds = [];

    /** whether the client has its inventory screen open */
    private bool $inventoryOpen = false;

    private ?NPC $npcDialogue = null;

    private int $npcDialogueId = 0;

    /** @var list<Packet> */
    private array $buffer = [];

    /** true once the player finished joining, stays true while disconnecting so leaving is still handled */
    private bool $joined = false;

    private int $chunkRadius = 0;

    /** @var array<string, true> chunks the client has, keyed "x:z" */
    private array $sentChunks = [];

    /** @var list<array{int, int}> chunks still to send, nearest first */
    private array $chunkQueue = [];

    /** @var array<string, true> chunks in the client's view distance */
    private array $wantedChunks = [];

    /** @var array<string, true> chunks being encoded on a worker */
    private array $encodingChunks = [];

    /** goes up when the sent chunks are forgotten, a chunk encoded before that is not sent */
    private int $chunkEpoch = 0;

    private bool $subChunkRequestsEnabled = false;

    /**
     * @var array<string, true>
     */
    private array $subChunkColumns = [];

    /**
     * @var SplQueue<array{SubChunkRequestPacket, array{int, int, int}}>
     */
    private SplQueue $subChunkQueue;

    private int $subChunksInFlight = 0;

    /** the dimension the client is in */
    private Dimension $dimension = Dimension::OVERWORLD;

    /** goes up with every dimension change, the client names it when its loading screen ends */
    private int $loadingScreenId = 0;

    /** the server tick the client was sent into another dimension, null once its loading screen is gone */
    private ?int $changingDimensionSince = null;

    /** where the client was teleported to, its movement is ignored until it arrives there */
    private ?Vector3 $pendingTeleport = null;

    private int $lastInputTick = 0;

    private bool $movementRewindEnabled = false;

    private ?float $lastMovementSpeed = null;

    private int $lastOffhandSwapTick = -1;

    private ?int $lastEmoteTick = null;

    private bool $bedrockAchievementsEnabled = false;

    private int $pendingTeleportTick = 0;

    private ?int $lastChunkX = null;
    private ?int $lastChunkZ = null;

    /** why the session is closing, used in the log message */
    private ?string $closeReason = null;

    private int $disconnectAtTick = 0;

    private ?string $remoteIp;

    public function __construct(Server $server, int $id, stdClass $signalingClaims, ?string $remoteIp = null){
        $this->remoteIp = $remoteIp;

        $this->server = $server;
        $this->id = $id;
        $this->signalingClaims = $signalingClaims;
        $this->compression = new PacketCompression();
        $this->chunkBlobs = new ChunkBlobCache();
        $this->subChunkQueue = new SplQueue();
    }

    public function getLastInputTick() : int{
        return $this->lastInputTick;
    }

    public function isMovementRewindEnabled() : bool{
        return $this->movementRewindEnabled;
    }

    public function sendMovementCorrection(Vector3 $velocity) : bool{
        $player = $this->player;

        if(!$this->movementRewindEnabled || $this->state !== self::STATE_IN_GAME || $this->lastInputTick <= 0 ||
            $player === null || !$player->isOnline() || $player->isDead() || $player->isSleeping() || $player->getVehicle() !== null ||
            $this->pendingTeleport !== null || $this->isChangingDimension()){
            return false;
        }

        $this->sendDataPacket(new CorrectPlayerMovePredictionPacket($player->getEyePosition(), $velocity, $player->isOnGround(), $this->lastInputTick));
        return true;
    }

    public function isGliding() : bool{
        return $this->player?->isGliding() ?? false;
    }

    public function getServer() : Server{
        return $this->server;
    }

    public function getId() : int{
        return $this->id;
    }

    public function getState() : int{
        return $this->state;
    }

    public function getPlayer() : ?Player{
        return $this->player;
    }

    public function supportsClientChunkCache() : bool{
        return $this->clientChunkCacheSupported;
    }

    public function isClientChunkCacheEnabled() : bool{
        return $this->clientChunkCacheEnabled && $this->clientChunkCacheSupported && Native::getChunkCacheEncoder() !== null;
    }

    public function setClientChunkCacheEnabled(bool $enabled) : void{
        $this->clientChunkCacheEnabled = $enabled;
    }

    public function isSubChunkRequestsEnabled() : bool{
        return $this->subChunkRequestsEnabled && Native::getSubChunkEncoder() !== null;
    }

    public function setSubChunkRequestsEnabled(bool $enabled) : void{
        $this->subChunkRequestsEnabled = $enabled;
    }

    public function getNetworkLatency() : ?int{
        return $this->state === self::STATE_IN_GAME ? $this->latencyMs : null;
    }

    public function hasReportedResourcePacksReady() : bool{
        return $this->resourcePacksReadyReported;
    }

    /**
     * @return array<string, ResourcePack>
     */
    public function getAppliedResourcePacks() : array{
        return $this->appliedResourcePacks;
    }

    public function getIdentity() : ?AuthenticatedLogin{
        return $this->identity;
    }

    /**
     * @internal
     */
    public function canSendBedrockAchievements() : bool{
        return $this->state === self::STATE_IN_GAME && $this->bedrockAchievementsEnabled &&
            !$this->server->isCheatsAllowed() && $this->player?->getGameMode() === GameMode::SURVIVAL;
    }

    public function getRemoteIp() : ?string{
        return $this->remoteIp;
    }

    /**
     * @return array<string, true>
     */
    public function getWantedChunks() : array{
        return $this->wantedChunks;
    }

    public function isConnected() : bool{
        return $this->state < self::STATE_DISCONNECTING;
    }

    public function getDisplayName() : string{
        return $this->displayName ?? "Session {$this->id}";
    }

    /**
     * Handles one raw payload from the transport. Errors disconnect this client only.
     */
    public function handlePayload(string $payload, bool $reliable) : void{
        if(!$this->isConnected()){
            return;
        }

        try{
            $this->handleBatch($payload, $reliable);
        }catch(Throwable $error){
            $this->server->getLogger()->debug("Session {$this->id}: " . $error::class . ": " . $error->getMessage());

            $this->disconnect($this->server->getLanguage()->translate("disconnect.error"), $error->getMessage());
        }
    }

    private function handleBatch(string $payload, bool $reliable) : void{
        $packets = $this->server->getPacketBatch()->decodeRaw($this->compression->decode($payload));

        if($this->state === self::STATE_NETWORK_SETTINGS){
            if(!$reliable || count($packets) !== 1){
                throw new UnexpectedValueException("The first batch must be one reliable network-settings request");
            }

            $decoded = $this->server->getPacketTranslator()->decode($packets[0]);

            if(!$decoded["packet"] instanceof RequestNetworkSettingsPacket || $decoded["senderSubClientId"] !== 0 || $decoded["targetSubClientId"] !== 0){
                throw new UnexpectedValueException("Expected RequestNetworkSettingsPacket from the primary client");
            }

            $this->handleNetworkSettings($decoded["packet"]);
            return;
        }

        foreach($packets as $buffer){
            if(!$this->isConnected()){
                return;
            }

            $this->handlePacketBuffer($buffer, $reliable);
        }
    }

    private function handlePacketBuffer(string $buffer, bool $reliable) : void{
        $header = (new BinaryReader($buffer))->readUnsignedVarInt();

        if(($header & ~0x3fff) !== 0){
            throw new UnexpectedValueException("Packet header contains unsupported bits");
        }

        $packetId = $header & 0x3ff;
        $fromPrimaryClient = (($header >> 10) & 0x03) === 0 && (($header >> 12) & 0x03) === 0;

        switch($packetId){
            case ProtocolPacketIds::REQUEST_NETWORK_SETTINGS_PACKET:
            case ProtocolPacketIds::NETWORK_SETTINGS_PACKET:
                throw new UnexpectedValueException("Unexpected network-settings packet after negotiation");

            case ProtocolPacketIds::LOGIN_PACKET:
                if($this->state !== self::STATE_LOGIN || !$reliable || !$fromPrimaryClient){
                    throw new UnexpectedValueException("Unexpected Login packet");
                }

                $this->handleLogin($this->decode($buffer, LoginPacket::class));
                return;
        }

        if($this->state === self::STATE_LOGIN){
            throw new UnexpectedValueException("Expected a Login packet");
        }

        $this->server->getLogger()->debug(sprintf("Session %d received packet 0x%03X: %d bytes", $this->id, $packetId, strlen($buffer)));

        if(DataPacketReceiveEvent::hasHandlers()){
            try{
                $packet = $this->server->getPacketTranslator()->decode($buffer)["packet"];
            }catch(Throwable){
                $packet = null;
            }

            $event = new DataPacketReceiveEvent($this, $packetId, $buffer, $packet);
            $event->call();

            if($event->isCancelled()){
                return;
            }
        }

        switch($packetId){
            case ProtocolPacketIds::CORRECT_PLAYER_MOVE_PREDICTION_PACKET:
                throw new UnexpectedValueException("Client sent CorrectPlayerMovePredictionPacket");

            case ProtocolPacketIds::NETWORK_STACK_LATENCY_PACKET:
                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient){
                    $this->handleLatencyResponse($this->decode($buffer, NetworkStackLatencyPacket::class));
                }
                return;

            case ProtocolPacketIds::SUB_CHUNK_REQUEST_PACKET:
                if($this->state >= self::STATE_SPAWNING && $this->state <= self::STATE_IN_GAME &&
                    $this->subChunkColumns !== [] && $reliable && $fromPrimaryClient){
                    $this->queueSubChunks($this->decode($buffer, SubChunkRequestPacket::class));
                }
                return;

            case ProtocolPacketIds::SUB_CHUNK_PACKET:
                throw new UnexpectedValueException("Client sent SubChunkPacket");

            case ProtocolPacketIds::CLIENT_CACHE_STATUS_PACKET:
                if($this->state === self::STATE_RESOURCE_PACKS && $reliable && $fromPrimaryClient){
                    $this->clientChunkCacheSupported = $this->decode($buffer, ClientCacheStatusPacket::class)->enabled;
                }
                return;

            case ProtocolPacketIds::CLIENT_CACHE_BLOB_STATUS_PACKET:
                if($this->state >= self::STATE_SPAWNING && $this->state <= self::STATE_IN_GAME &&
                    $this->clientChunkCacheSupported && $reliable && $fromPrimaryClient){
                    foreach($this->chunkBlobs->acknowledge($this->decode($buffer, ClientCacheBlobStatusPacket::class)) as $response){
                        $this->sendDataPacket($response, true);
                    }
                }
                return;

            case ProtocolPacketIds::CLIENT_CACHE_MISS_RESPONSE_PACKET:
                throw new UnexpectedValueException("Client sent ClientCacheMissResponsePacket");

            case ProtocolPacketIds::RESOURCE_PACKS_READY_FOR_VALIDATION_PACKET:
                if($reliable && $fromPrimaryClient){
                    $this->decode($buffer, ResourcePacksReadyForValidationPacket::class);
                    $this->resourcePacksReadyReported = true;
                }
                return;

            case ProtocolPacketIds::RESOURCE_PACK_CHUNK_REQUEST_PACKET:
                if($this->state !== self::STATE_RESOURCE_PACKS || !$reliable || !$fromPrimaryClient || $this->resourcePacks === null){
                    throw new UnexpectedValueException("Unexpected resource-pack chunk request");
                }

                $request = $this->decode($buffer, ResourcePackChunkRequestPacket::class);
                $this->sendDataPackets($this->resourcePacks->handleChunkRequest($request));
                return;

            case ProtocolPacketIds::RESOURCE_PACK_CLIENT_RESPONSE_PACKET:
                if($this->state !== self::STATE_RESOURCE_PACKS || !$reliable || !$fromPrimaryClient){
                    throw new UnexpectedValueException("Unexpected resource-pack response");
                }

                $this->handleResourcePackResponse($this->decode($buffer, ResourcePackClientResponsePacket::class));
                return;

            case ProtocolPacketIds::SERVERBOUND_PACK_SETTING_CHANGE_PACKET:
                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $this->player !== null && PlayerResourcePackSettingChangeEvent::hasHandlers()){
                    $packet = $this->decode($buffer, ServerboundPackSettingChangePacket::class);
                    $pack = $this->appliedResourcePacks[(string) $packet->packId] ?? null;

                    if($pack !== null && $packet->settingName !== "" && (!is_float($packet->value) || is_finite($packet->value))){
                        new PlayerResourcePackSettingChangeEvent($this->player, $pack, $packet->settingName, $packet->value)->call();
                    }
                }
                return;

            case ProtocolPacketIds::PLAYER_SKIN_PACKET:
                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $this->player !== null){
                    $this->handlePlayerSkin($this->player, $this->decode($buffer, PlayerSkinPacket::class));
                }
                return;

            case ProtocolPacketIds::REQUEST_CHUNK_RADIUS_PACKET:
                if($this->state < self::STATE_SPAWNING){
                    throw new UnexpectedValueException("Chunk radius requested before StartGame");
                }

                $this->handleRequestChunkRadius($this->decode($buffer, RequestChunkRadiusPacket::class));
                return;

            case ProtocolPacketIds::SET_LOCAL_PLAYER_AS_INITIALIZED_PACKET:
                $this->handleLocalPlayerInitialized($this->decode($buffer, SetLocalPlayerAsInitializedPacket::class));
                return;

            case ProtocolPacketIds::PLAYER_AUTH_INPUT_PACKET:
                if($this->player !== null && $this->state >= self::STATE_LOADING){
                    $this->handlePlayerAuthInput($this->decode($buffer, PlayerAuthInputPacket::class));
                }
                return;

            case ProtocolPacketIds::RESPAWN_PACKET:
                $this->handleRespawn($this->decode($buffer, RespawnPacket::class));
                return;

            case ProtocolPacketIds::MOB_EQUIPMENT_PACKET:
                $this->handleMobEquipment($this->decode($buffer, MobEquipmentPacket::class));
                return;

            case ProtocolPacketIds::INTERACT_PACKET:
                $this->handleInteract($this->decode($buffer, InteractPacket::class), $reliable && $fromPrimaryClient);
                return;

            case ProtocolPacketIds::NPC_REQUEST_PACKET:
                if($reliable && $fromPrimaryClient && $this->state === self::STATE_IN_GAME && $this->npcDialogue !== null){
                    $this->handleNpcRequest($this->decode($buffer, NpcRequestPacket::class));
                }
                return;

            case ProtocolPacketIds::SHOW_CREDITS_PACKET:
                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $this->player?->isShowingCredits()){
                    $packet = $this->decode($buffer, ShowCreditsPacket::class);

                    if($packet->status === ShowCreditsPacket::END && $packet->actorRuntimeId === $this->player->getId()){
                        $this->player->finishCredits();
                    }
                }
                return;

            case ProtocolPacketIds::PLAYER_ACTION_PACKET:
                if($this->state === self::STATE_IN_GAME){
                    $this->handlePlayerAction($this->decode($buffer, PlayerActionPacket::class));
                }
                return;

            case ProtocolPacketIds::SERVERBOUND_LOADING_SCREEN_PACKET:
                if($this->state === self::STATE_IN_GAME){
                    $this->handleLoadingScreen($this->decode($buffer, ServerboundLoadingScreenPacket::class));
                }
                return;

            case ProtocolPacketIds::ITEM_STACK_REQUEST_PACKET:
                if($this->state === self::STATE_IN_GAME){
                    $this->itemStackRequestHandler?->handle($this->decode($buffer, ItemStackRequestPacket::class));
                }
                return;

            case ProtocolPacketIds::REQUEST_ABILITY_PACKET:
                $player = $this->player;

                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $player !== null && !$player->isDead()){
                    $packet = $this->decode($buffer, RequestAbilityPacket::class);

                    if($packet->ability === RequestAbilityPacket::FLYING && is_bool($packet->value) &&
                        $packet->value !== $player->isFlying() && (!$packet->value || $player->getAllowFlight())){
                        $player->onClientFlightToggle($packet->value);
                    }else{
                        $this->sendAbilities();
                    }
                }
                return;

            case ProtocolPacketIds::UPDATE_CLIENT_OPTIONS_PACKET:
                if($this->state >= self::STATE_SPAWNING && $this->state <= self::STATE_IN_GAME &&
                    $reliable && $fromPrimaryClient && $this->player !== null){
                    $packet = $this->decode($buffer, UpdateClientOptionsPacket::class);
                    $mode = $packet->graphicsMode === null ? null : GraphicsMode::tryFrom($packet->graphicsMode);
                    $this->player->updateClientOptions($mode, $packet->filterProfanity);
                }
                return;

            case ProtocolPacketIds::SET_PLAYER_INVENTORY_OPTIONS_PACKET:
                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $this->player !== null){
                    $packet = $this->decode($buffer, SetPlayerInventoryOptionsPacket::class);
                    $this->player->setInventoryOptions($packet->options, false);
                }
                return;

            case ProtocolPacketIds::PLAYER_TOGGLE_ARMOR_VISIBILITY_REQUEST_PACKET:
                $player = $this->player;

                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $player !== null && !$player->isDead()){
                    $packet = $this->decode($buffer, PlayerToggleArmorVisibilityRequestPacket::class);
                    $visible = !$packet->hideArmor;

                    if($visible !== $player->isArmorVisible()){
                        $event = new PlayerArmorVisibilityChangeEvent($player, $visible);
                        $event->call();

                        if(!$event->isCancelled()){
                            $player->setArmorVisible($visible);
                        }
                    }
                }
                return;

            case ProtocolPacketIds::SET_PLAYER_FURNACE_OPTIONS_PACKET:
                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $this->player !== null){
                    $packet = $this->decode($buffer, SetPlayerFurnaceOptionsPacket::class);

                    if($packet->furnaceType !== FurnaceOptions::NONE){
                        $this->player->setFurnaceOptions($packet->furnaceType, $packet->options, false);
                    }
                }
                return;

            case ProtocolPacketIds::MODAL_FORM_RESPONSE_PACKET:
                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $this->player !== null){
                    $this->player->getForms()->handleResponse($this->decode($buffer, ModalFormResponsePacket::class));
                }
                return;

            case ProtocolPacketIds::SERVERBOUND_DATA_DRIVEN_SCREEN_CLOSED_PACKET:
                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $this->player !== null){
                    $this->player->getForms()->handleDataDrivenScreenClosed($this->decode($buffer, ServerboundDataDrivenScreenClosedPacket::class));
                }
                return;

            case ProtocolPacketIds::SERVERBOUND_DATA_STORE_PACKET:
                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $this->player !== null){
                    $packet = $this->decode($buffer, ServerboundDataStorePacket::class);

                    if($packet->update !== null){
                        $this->player->getForms()->handleDataStoreUpdate($packet->update);
                    }
                }
                return;

            case ProtocolPacketIds::CLIENTBOUND_DATA_STORE_PACKET:
            case ProtocolPacketIds::CLIENTBOUND_DATA_DRIVEN_UI_SHOW_SCREEN_PACKET:
            case ProtocolPacketIds::CLIENTBOUND_DATA_DRIVEN_UI_CLOSE_SCREEN_PACKET:
            case ProtocolPacketIds::CLIENTBOUND_DATA_DRIVEN_UI_RELOAD_PACKET:
                throw new UnexpectedValueException("Client sent a server-only data-driven UI packet");

            case ProtocolPacketIds::SERVER_SETTINGS_REQUEST_PACKET:
                if($this->state >= self::STATE_SPAWNING && $this->state <= self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $this->player !== null){
                    $this->decode($buffer, ServerSettingsRequestPacket::class);
                    $this->player->getForms()->sendServerSettings();
                }
                return;

            case ProtocolPacketIds::BOSS_EVENT_PACKET:
                if($this->state === self::STATE_IN_GAME && $fromPrimaryClient && $this->player !== null){
                    $packet = $this->decode($buffer, BossEventPacket::class);

                    if($packet->type === BossEventPacket::TYPE_QUERY && $packet->actorUniqueId === $this->player->getId()){
                        $this->player->getBossBar()->resend();
                    }
                }
                return;

            case ProtocolPacketIds::ANVIL_DAMAGE_PACKET:
                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient){
                    $this->handleAnvilDamage($this->decode($buffer, AnvilDamagePacket::class));
                }
                return;

            case ProtocolPacketIds::INVENTORY_TRANSACTION_PACKET:
                if($this->state === self::STATE_IN_GAME){
                    $this->handleInventoryTransaction($this->decode($buffer, InventoryTransactionPacket::class));
                }
                return;

            case ProtocolPacketIds::POSITION_TRACKING_DB_CLIENT_REQUEST_PACKET:
                $player = $this->player;

                if($this->state === self::STATE_IN_GAME && $player !== null){
                    $packet = $this->decode($buffer, PositionTrackingDBClientRequestPacket::class);

                    if($packet->action === PositionTrackingDBClientRequestPacket::ACTION_QUERY){
                        $lodestones = $this->server->getLodestones();

                        if($lodestones->has($packet->trackingId)){
                            $this->lodestoneTrackingIds[$packet->trackingId] = true;
                        }

                        $this->sendDataPacket($lodestones->getPacket($player->getWorld(), $packet->trackingId));
                    }
                }
                return;

            case ProtocolPacketIds::BLOCK_ACTOR_DATA_PACKET:
                if($this->state === self::STATE_IN_GAME && $this->player !== null && !$this->player->isDead()){
                    $packet = $this->decode($buffer, BlockActorDataPacket::class);
                    $this->player->getBlockPlacer()->editSign($packet->x, $packet->y, $packet->z, $packet->nbt);
                }
                return;

            case ProtocolPacketIds::EMOTE_LIST_PACKET:
                if($this->state >= self::STATE_SPAWNING && $this->state <= self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $this->player !== null){
                    $packet = $this->decode($buffer, EmoteListPacket::class);

                    if($packet->actorRuntimeId === $this->player->getId()){
                        $this->player->updateEquippedEmotes($packet->emoteIds);
                    }
                }
                return;

            case ProtocolPacketIds::EMOTE_PACKET:
                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $this->player !== null){
                    $packet = $this->decode($buffer, EmotePacket::class);
                    $tick = $this->server->getCurrentTick();

                    if($packet->actorRuntimeId === $this->player->getId() && ($packet->flags & EmotePacket::SERVER_SIDE) === 0 &&
                        ($this->lastEmoteTick === null || $tick - $this->lastEmoteTick >= 5)){
                        $this->lastEmoteTick = $tick;
                        $this->player->playEmote($packet->emoteId, $packet->lengthTicks, ($packet->flags & EmotePacket::MUTE_CHAT) !== 0, false);
                    }
                }
                return;

            case ProtocolPacketIds::ACTOR_EVENT_PACKET:
                $this->handleActorEvent($this->decode($buffer, ActorEventPacket::class));
                return;

            case ProtocolPacketIds::SERVERBOUND_STONECUTTER_SET_RECIPE_PACKET:
                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $this->player !== null && !$this->player->isDead()){
                    $request = $this->decode($buffer, ServerboundStonecutterSetRecipePacket::class);

                    if($this->inventoryManager?->getWindow()?->getWindowId() === $request->containerId){
                        $this->inventoryManager->setStonecutterRecipeIndex($request->recipeIndex);
                    }
                }
                return;

            case ProtocolPacketIds::CLIENTBOUND_STONECUTTER_SET_RECIPE_PACKET:
                throw new UnexpectedValueException("Client sent ClientboundStonecutterSetRecipePacket");

            case ProtocolPacketIds::VIRTUAL_CONTAINER_OPEN_PACKET:
                throw new UnexpectedValueException("Client sent VirtualContainerOpenPacket");

            case ProtocolPacketIds::VIRTUAL_CONTAINER_CLOSE_PACKET:
                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient){
                    $this->inventoryManager?->handleVirtualContainerClose($this->decode($buffer, VirtualContainerClosePacket::class));
                }
                return;

            case ProtocolPacketIds::CLIENTBOUND_MATCHMAKING_STATE_PACKET:
                throw new UnexpectedValueException("Client sent ClientboundMatchmakingStatePacket");

            case ProtocolPacketIds::PARTY_CHANGED_PACKET:
                if($this->state >= self::STATE_SPAWNING && $this->state <= self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $this->player !== null){
                    $packet = $this->decode($buffer, PartyChangedPacket::class);
                    $this->player->updatePartyInfo($packet->party);
                }
                return;

            case ProtocolPacketIds::SEND_PARTY_DESTINATION_COOKIE_PACKET:
                throw new UnexpectedValueException("Client sent SendPartyDestinationCookiePacket");

            case ProtocolPacketIds::PARTY_DESTINATION_COOKIE_RESPONSE_PACKET:
                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $this->player !== null){
                    $packet = $this->decode($buffer, PartyDestinationCookieResponsePacket::class);
                    $this->player->handlePartyDestinationResponse($packet->cookie, $packet->accepted);
                }
                return;

            case ProtocolPacketIds::SERVER_PRESENCE_INFO_PACKET:
            case ProtocolPacketIds::SERVER_STORE_INFO_PACKET:
            case ProtocolPacketIds::SHOW_STORE_OFFER_PACKET:
                throw new UnexpectedValueException("Client sent a server-only presence or store packet");

            case ProtocolPacketIds::REQUEST_PERMISSIONS_PACKET:
                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $this->player?->isOp()){
                    $this->handlePermissionRequest($this->player, $this->decode($buffer, RequestPermissionsPacket::class));
                }
                return;

            case ProtocolPacketIds::SIMPLE_EVENT_PACKET:
                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $this->player !== null){
                    $this->handleSimpleEvent($this->player, $this->decode($buffer, SimpleEventPacket::class));
                }
                return;

            case ProtocolPacketIds::SERVERBOUND_MATCHMAKING_CANCEL_PACKET:
                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient){
                    $this->decode($buffer, ServerboundMatchmakingCancelPacket::class);
                    $this->player?->handleMatchmakingCancel();
                }
                return;

            case ProtocolPacketIds::SERVERBOUND_CURSOR_ITEM_DRAG_PACKET:
                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $this->player?->isAlive()){
                    $packet = $this->decode($buffer, ServerboundCursorItemDragPacket::class);
                    $dragging = $packet->state === CursorItemDragState::START;

                    if(!$dragging || (!$this->isChangingDimension() && $this->player->getGameMode() !== GameMode::SPECTATOR &&
                        ($this->inventoryOpen || $this->inventoryManager?->getWindow() !== null))){
                        $this->player->updateCursorItemDrag($dragging);
                    }
                }
                return;

            case ProtocolPacketIds::CONTAINER_CLOSE_PACKET:
                $this->handleContainerClose($this->decode($buffer, ContainerClosePacket::class));
                return;

            case ProtocolPacketIds::SERVERBOUND_REGISTER_AUDIO_CONTENT_PACKET:
                if($this->state >= self::STATE_SPAWNING && $this->state <= self::STATE_IN_GAME &&
                    $reliable && $fromPrimaryClient && $this->player !== null){
                    $packet = $this->decode($buffer, ServerboundRegisterAudioContentPacket::class);

                    if($packet->registrations !== [] && PlayerAudioContentRegistrationEvent::hasHandlers()){
                        (new PlayerAudioContentRegistrationEvent($this->player, $packet->registrations))->call();
                    }
                }
                return;

            case ProtocolPacketIds::SERVERBOUND_REQUEST_ONLINE_MUSIC_PLAYBACK_PACKET:
                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $this->player !== null){
                    $packet = $this->decode($buffer, ServerboundRequestOnlineMusicPlaybackPacket::class);
                    $this->player->handleOnlineMusicRequest($packet->requestId, $packet->soundEventName);
                }
                return;

            case ProtocolPacketIds::CLIENTBOUND_PLAY_AUDIO_CONTENT_PACKET:
            case ProtocolPacketIds::CLIENTBOUND_ONLINE_MUSIC_PLAYBACK_RESPONSE_PACKET:
            case ProtocolPacketIds::CLIENTBOUND_MUSIC_PLAYBACK_FAILURE_PACKET:
                throw new UnexpectedValueException("Client sent a server music playback packet");

            case ProtocolPacketIds::MAP_INFO_REQUEST_PACKET:
                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $this->player !== null && !$this->player->isDead()){
                    $packet = $this->decode($buffer, MapInfoRequestPacket::class);
                    $this->server->getMapManager()->requestMap($this->player, $packet->mapId, $this->server->getCurrentTick());
                }
                return;

            case ProtocolPacketIds::BOOK_EDIT_PACKET:
                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $this->player !== null){
                    $this->player->getBookEditor()->handle($this->decode($buffer, BookEditPacket::class));
                }
                return;

            case ProtocolPacketIds::BLOCK_PICK_REQUEST_PACKET:
                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $this->player !== null){
                    $packet = $this->decode($buffer, BlockPickRequestPacket::class);
                    $this->player->pickBlock($packet->x, $packet->y, $packet->z, $packet->withData);
                }
                return;

            case ProtocolPacketIds::ACTOR_PICK_REQUEST_PACKET:
                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $this->player !== null){
                    $packet = $this->decode($buffer, ActorPickRequestPacket::class);
                    $this->player->pickActor($packet->actorUniqueId);
                }
                return;

            case ProtocolPacketIds::LECTERN_UPDATE_PACKET:
                if($this->state === self::STATE_IN_GAME && $this->player !== null && !$this->player->isDead()){
                    $packet = $this->decode($buffer, LecternUpdatePacket::class);
                    $this->player->getBlockPlacer()->turnLecternPage($packet->x, $packet->y, $packet->z, $packet->page);
                }
                return;

            case ProtocolPacketIds::PLAYER_TOGGLE_CRAFTER_SLOT_REQUEST_PACKET:
                if($this->state === self::STATE_IN_GAME && $this->player !== null && !$this->player->isDead()){
                    $packet = $this->decode($buffer, PlayerToggleCrafterSlotRequestPacket::class);
                    $this->player->getContainerOpener()->toggleCrafterSlot($packet->x, $packet->y, $packet->z, $packet->slot, $packet->disabled);
                }
                return;

            case ProtocolPacketIds::COMMAND_REQUEST_PACKET:
                $packet = $this->decode($buffer, CommandRequestPacket::class);
                $this->dispatchPlayerCommand($packet->command, $packet->origin);
                return;

            case ProtocolPacketIds::SETTINGS_COMMAND_PACKET:
                if($reliable && $fromPrimaryClient && $this->state === self::STATE_IN_GAME && $this->player?->isOp()){
                    $packet = $this->decode($buffer, SettingsCommandPacket::class);
                    $this->dispatchPlayerCommand($packet->command, suppressOutput: $packet->suppressOutput, fromSettingsMenu: true);
                }
                return;

            case ProtocolPacketIds::SCRIPT_MESSAGE_PACKET:
                if($reliable && $fromPrimaryClient && $this->state === self::STATE_IN_GAME && $this->player !== null){
                    $packet = $this->decode($buffer, ScriptMessagePacket::class);

                    if($packet->identifier !== ""){
                        new PlayerScriptMessageEvent($this->player, $packet->identifier, $packet->message)->call();
                    }
                }
                return;

            case ProtocolPacketIds::PACKET_VIOLATION_WARNING_PACKET:
                if($fromPrimaryClient){
                    $packet = $this->decode($buffer, PacketViolationWarningPacket::class);
                    $context = json_encode(substr($packet->context, 0, 512), JSON_INVALID_UTF8_SUBSTITUTE);
                    $this->server->getLogger()->debug(sprintf("Session %d: client reported packet violation for 0x%03X (type %d, severity %d): %s",
                        $this->id, $packet->packetId, $packet->type, $packet->severity, $context));
                }
                return;

            case ProtocolPacketIds::SERVERBOUND_DIAGNOSTICS_PACKET:
                if($fromPrimaryClient && $this->state === self::STATE_IN_GAME && $this->player !== null && PlayerClientDiagnosticsEvent::hasHandlers()){
                    $packet = $this->decode($buffer, ServerboundDiagnosticsPacket::class);
                    new PlayerClientDiagnosticsEvent($this->player, $packet)->call();
                }
                return;

            case ProtocolPacketIds::CLIENT_MOVEMENT_PREDICTION_SYNC_PACKET:
                if($fromPrimaryClient && $this->state === self::STATE_IN_GAME && $this->player !== null && PlayerMovementPredictionSyncEvent::hasHandlers()){
                    $packet = $this->decode($buffer, ClientMovementPredictionSyncPacket::class);
                    $player = $this->player;
                    $vehicle = $player->getVehicle();
                    $actor = $packet->actorUniqueId === $player->getId() ? $player : null;

                    if($actor === null && $vehicle instanceof Entity && $vehicle->getDriver() === $player && $vehicle->getId() === $packet->actorUniqueId){
                        $actor = $vehicle;
                    }

                    if($actor !== null){
                        new PlayerMovementPredictionSyncEvent($player, $actor, $packet)->call();
                    }
                }
                return;

            case ProtocolPacketIds::TEXT_PACKET:
                $this->handleText($this->decode($buffer, TextPacket::class));
                return;

            case ProtocolPacketIds::CLIENTBOUND_DEBUG_RENDERER_PACKET:
            case ProtocolPacketIds::PRIMITIVE_SHAPES_PACKET:
                throw new UnexpectedValueException("Client sent a server-only debug drawing packet");

            case ProtocolPacketIds::CLIENT_CAMERA_AIM_ASSIST_PACKET:
                if($this->state === self::STATE_IN_GAME && $reliable && $fromPrimaryClient && $this->player !== null && !$this->player->isDead()){
                    $this->player->handleClientCameraAimAssist($this->decode($buffer, ClientCameraAimAssistPacket::class));
                }
                return;

            case ProtocolPacketIds::CAMERA_AIM_ASSIST_PACKET:
            case ProtocolPacketIds::CAMERA_AIM_ASSIST_PRESETS_PACKET:
            case ProtocolPacketIds::CAMERA_AIM_ASSIST_ACTOR_PRIORITY_PACKET:
            case ProtocolPacketIds::CAMERA_SPLINE_PACKET:
                throw new UnexpectedValueException("Client sent a server-only camera packet");

            case ProtocolPacketIds::CLIENTBOUND_TEXTURE_SHIFT_PACKET:
                throw new UnexpectedValueException("Client sent a server-only texture shift packet");

            case ProtocolPacketIds::AVAILABLE_ACTOR_IDENTIFIERS_PACKET:
            case ProtocolPacketIds::SPAWN_EXPERIENCE_ORB_PACKET:
                throw new UnexpectedValueException("Client sent a server-only actor packet");

            case ProtocolPacketIds::GAME_TEST_REQUEST_PACKET:
                if($reliable && $fromPrimaryClient && $this->state === self::STATE_IN_GAME && $this->player?->isOp()){
                    $this->handleGameTestRequest($this->player, $this->decode($buffer, GameTestRequestPacket::class));
                }
                return;

            case ProtocolPacketIds::GAME_TEST_RESULTS_PACKET:
                throw new UnexpectedValueException("Client sent GameTestResultsPacket");

            case ProtocolPacketIds::COMMAND_BLOCK_UPDATE_PACKET:
                if($reliable && $fromPrimaryClient && $this->state === self::STATE_IN_GAME &&
                    $this->player?->getGameMode() === GameMode::CREATIVE && $this->player->isOp()){
                    $this->handleCommandBlockUpdate($this->player, $this->decode($buffer, CommandBlockUpdatePacket::class));
                }
                return;

            case ProtocolPacketIds::STRUCTURE_BLOCK_UPDATE_PACKET:
                if($reliable && $fromPrimaryClient && $this->state === self::STATE_IN_GAME &&
                    $this->player?->getGameMode() === GameMode::CREATIVE && $this->player->isOp()){
                    $this->handleStructureBlockUpdate($this->player, $this->decode($buffer, StructureBlockUpdatePacket::class));
                }
                return;

            case ProtocolPacketIds::STRUCTURE_TEMPLATE_DATA_REQUEST_PACKET:
                if($reliable && $fromPrimaryClient && $this->state === self::STATE_IN_GAME &&
                    $this->player?->getGameMode() === GameMode::CREATIVE && $this->player->isOp()){
                    $this->handleStructureTemplateRequest($this->decode($buffer, StructureTemplateDataRequestPacket::class));
                }
                return;

            case ProtocolPacketIds::UPDATE_TRADE_PACKET:
                throw new UnexpectedValueException("Client sent UpdateTradePacket");

            case ProtocolPacketIds::UPDATE_EQUIP_PACKET:
                throw new UnexpectedValueException("Client sent UpdateEquipPacket");

            case ProtocolPacketIds::STRUCTURE_TEMPLATE_DATA_RESPONSE_PACKET:
                throw new UnexpectedValueException("Client sent StructureTemplateDataResponsePacket");

            case ProtocolPacketIds::TRIM_DATA_PACKET:
                throw new UnexpectedValueException("Client sent TrimDataPacket");

            case ProtocolPacketIds::TICKING_AREAS_LOAD_STATUS_PACKET:
            case ProtocolPacketIds::CLIENTBOUND_ATTRIBUTE_LAYER_SYNC_PACKET:
            case ProtocolPacketIds::SYNC_WORLD_CLOCKS_PACKET:
            case ProtocolPacketIds::SERVER_STATS_PACKET:
                throw new UnexpectedValueException("Client sent a server-only world status packet");

            case ProtocolPacketIds::SET_HEALTH_PACKET:
                throw new UnexpectedValueException("Client sent SetHealthPacket");

            case ProtocolPacketIds::RESOURCE_PACKS_INFO_PACKET:
            case ProtocolPacketIds::RESOURCE_PACK_STACK_PACKET:
            case ProtocolPacketIds::RESOURCE_PACK_DATA_INFO_PACKET:
            case ProtocolPacketIds::RESOURCE_PACK_CHUNK_DATA_PACKET:
                throw new UnexpectedValueException("Client sent a server-only resource-pack packet");
        }

        //everything else is not handled yet
    }

    /**
     * @template T of Packet
     * @param class-string<T> $class
     * @return T
     */
    private function decode(string $buffer, string $class) : Packet{
        $packet = $this->server->getPacketTranslator()->decode($buffer)["packet"];

        if(!$packet instanceof $class){
            throw new UnexpectedValueException("Packet registered for " . $class::getPacketId() . " is not {$class}");
        }

        return $packet;
    }

    /**
     * Sends a packet. In game it waits for the end of the tick and goes out in one batch with
     * the rest, unless $immediate.
     */
    public function sendDataPacket(Packet $packet, bool $immediate = false) : void{
        $this->sendDataPackets([$packet], $immediate);
    }

    /**
     * @param list<Packet> $packets
     */
    public function sendDataPackets(array $packets, bool $immediate = false) : void{
        if($packets === [] || !$this->isConnected()){
            return;
        }

        if($this->state === self::STATE_IN_GAME && !$immediate){
            foreach($packets as $packet){
                $this->buffer[] = $packet;
            }

            return;
        }

        $this->flush();

        if($this->isConnected()){
            $this->sendBatch($packets);
        }
    }

    public function flush() : void{
        if($this->buffer === []){
            return;
        }

        $packets = $this->buffer;
        $this->buffer = [];

        if($this->isConnected()){
            $this->sendBatch($packets);
        }
    }

    /**
     * @param list<Packet> $packets
     */
    private function sendBatch(array $packets) : void{
        if(DataPacketSendEvent::hasHandlers()){
            $event = new DataPacketSendEvent($this, $packets);
            $event->call();

            if($event->isCancelled()){
                return;
            }

            $packets = $event->getPackets();

            if($packets === []){
                return;
            }
        }

        foreach(array_chunk($this->batchBlockUpdates($packets), PacketBatch::MAX_PACKETS) as $part){
            if(!$this->isConnected()){
                return;
            }

            $batch = $this->server->getPacketBatch()->encode($part);
            $this->server->getTransport()->sendReliable($this->id, $this->compression->encode($batch));
        }
    }

    /**
     * @param list<Packet> $packets
     * @return list<Packet>
     */
    private function batchBlockUpdates(array $packets) : array{
        $result = [];
        $run = [];
        $section = null;
        $layer = 0;

        foreach($packets as $packet){
            $key = null;

            if($packet::class === UpdateBlockPacket::class && ($packet->layer === 0 || $packet->layer === 1)){
                $key = ($packet->x >> 4) . ":" . ($packet->y >> 4) . ":" . ($packet->z >> 4);
            }

            // The wire format sends the primary layer before the extra layer.
            if($run !== [] && ($key !== $section || $packet->layer < $layer || count($run) === UpdateSubChunkBlocksPacket::MAX_ENTRIES)){
                $result[] = self::packBlockUpdates($run);
                $run = [];
            }

            if($key === null){
                $result[] = $packet;
            }else{
                $run[] = $packet;
                $section = $key;
                $layer = $packet->layer;
            }
        }

        if($run !== []){
            $result[] = self::packBlockUpdates($run);
        }

        return $result;
    }

    /**
     * @param non-empty-list<UpdateBlockPacket> $updates
     */
    private static function packBlockUpdates(array $updates) : Packet{
        $first = $updates[0];

        if(count($updates) === 1){
            return $first;
        }

        $packet = new UpdateSubChunkBlocksPacket($first->x & ~15, $first->y & ~15, $first->z & ~15);

        foreach($updates as $update){
            $entry = new BlockChangeEntry($update->x, $update->y, $update->z, $update->blockNetworkId, $update->flags);

            if($update->layer === 0){
                $packet->blocks[] = $entry;
            }else{
                $packet->extras[] = $entry;
            }
        }

        return $packet;
    }

    /**
     * Shows $message on the client's disconnect screen, then closes the connection shortly after.
     *
     * @param string|null $logReason what to write in the server log, if different from the message
     */
    public function disconnect(string $message, ?string $logReason = null) : void{
        if(!$this->isConnected()){
            return;
        }

        if($this->compression->isEnabled()){
            $this->sendDataPacket(DisconnectPacket::create($message), true);

            if(!$this->isConnected()){
                return;
            }
        }

        $this->closeReason = $logReason ?? $message;
        $this->state = self::STATE_DISCONNECTING;
        $this->disconnectAtTick = $this->server->getCurrentTick() + self::DISCONNECT_DELAY_TICKS;
    }

    public function transfer(string $address, int $port = 19132, ?string $reason = null) : bool{
        if($this->state !== self::STATE_IN_GAME){
            return false;
        }

        $this->sendDataPacket(TransferPacket::create($address, $port), true);

        if(!$this->isConnected()){
            return false;
        }

        $this->closeReason = $reason ?? "Transferred to another server";
        $this->state = self::STATE_DISCONNECTING;
        $this->disconnectAtTick = $this->server->getCurrentTick() + self::DISCONNECT_DELAY_TICKS;

        return true;
    }

    /**
     * Called every server tick.
     */
    public function tick(int $currentTick, int $now) : void{
        if($this->state === self::STATE_DISCONNECTING){
            if($currentTick >= $this->disconnectAtTick){
                $this->server->getTransport()->disconnect($this->id, $this->closeReason ?? "Disconnected");
            }

            return;
        }

        if($this->resourcePacks !== null && $this->resourcePacks->isExpired($now)){
            $this->disconnect($this->server->getLanguage()->translate("disconnect.timeout"), "Resource-pack negotiation timed out");
            return;
        }

        if($this->pendingTeleport !== null && $currentTick - $this->pendingTeleportTick > self::TELEPORT_RESEND_TICKS){
            $this->sendTeleport();
        }

        if($this->state === self::STATE_IN_GAME && $currentTick % self::LATENCY_PROBE_TICKS === $this->id % self::LATENCY_PROBE_TICKS){
            if($this->latencyTimestamp !== null){
                $this->latencyMs = null;
            }

            $this->latencyTimestamp = random_int(1, 0x7fffffff);
            $this->latencySentAt = $now;
            $this->sendDataPacket(new NetworkStackLatencyPacket($this->latencyTimestamp, true));
        }

        $this->inventoryManager?->tick($currentTick);

        if($this->joined && $this->player !== null){
            $this->player->expireOnlineMusicRequests($currentTick);
            $this->player->tick($currentTick);

            if($currentTick % LocatorBar::UPDATE_TICKS === $this->player->getId() % LocatorBar::UPDATE_TICKS){
                $this->player->getLocatorBar()->tick();
            }
        }

        $this->sendQueuedChunks();
        $this->sendQueuedSubChunks();

        if($this->gameTestRun !== null && ($result = $this->gameTestRun->tick()) !== null){
            $this->gameTestRun = null;
            $this->sendDataPacket($result);
        }
    }

    /**
     * Called once when the transport has closed the connection.
     */
    public function onClose(string $transportReason) : void{
        if($this->state === self::STATE_CLOSED){
            return;
        }

        $wasInGame = $this->joined;
        $reason = $this->closeReason ?? $transportReason;

        $this->state = self::STATE_CLOSED;
        $this->buffer = [];
        $this->gameTestRun = null;
        $this->npcDialogue = null;
        $this->player?->updateCursorItemDrag(false);

        $logger = $this->server->getLogger();
        $language = $this->server->getLanguage();

        if($this->displayName === null){
            $logger->debug("Session {$this->id} closed before login: {$reason}");
        }elseif($wasInGame && $this->closeReason === null && $transportReason === "Connection closed"){
            $logger->info($language->translate("player.left", ["player" => $this->displayName]));
        }else{
            $logger->info($language->translate("player.lost", ["player" => $this->displayName, "reason" => $reason]));
        }

        $this->inventoryManager?->closeWindow(false);

        if($wasInGame && $this->player !== null){
            $this->server->onPlayerQuit($this->player, $reason);
        }

        $this->player?->close();
        $this->resourcePacks = null;
        $this->chunkBlobs->clear();
        $this->forgetChunks();
    }

    public function syncWorldDifficulty(int $difficulty) : void{
        $this->sendDataPacket(SetDifficultyPacket::create(Difficulty::from($difficulty)->value));
    }

    public function syncDefaultGameMode(GameMode $mode) : void{
        $this->sendDataPacket(SetDefaultGameTypePacket::create($mode->value));
    }

    public function sendGameMode() : void{
        if($this->player !== null){
            if($this->player->getGameMode() === GameMode::SPECTATOR){
                $this->inventoryManager?->closeVirtualContainer();
                $this->player->updateCursorItemDrag(false);
            }

            $this->sendDataPacket(new UpdatePlayerGameTypePacket($this->player->getGameMode()->value,
                $this->player->getId(), $this->lastInputTick));
            $this->sendAbilities();
        }
    }

    public function sendAdventureSettings() : void{
        if($this->player !== null){
            $this->sendDataPacket(new UpdateAdventureSettingsPacket(
                showNameTags: $this->player->getShowNameTags(),
                autoJump: $this->player->getAutoJump()
            ));
        }
    }

    public function sendAbilities(bool $broadcast = false) : void{
        $player = $this->player;

        if($player === null){
            return;
        }

        $packet = $this->createAbilitiesPacket($player);
        $this->sendDataPacket($packet);

        if($broadcast){
            foreach($player->getViewers() as $viewer){
                $viewer->getNetworkSession()->sendDataPacket($packet);
            }
        }
    }

    private function createAbilitiesPacket(Player $player) : UpdateAbilitiesPacket{
        $mode = $player->getGameMode();
        $values = AbilityLayer::WALK_SPEED | AbilityLayer::FLY_SPEED | AbilityLayer::VERTICAL_FLY_SPEED;

        if($player->getAllowFlight()){
            $values |= AbilityLayer::MAY_FLY;
        }

        if($player->isFlying()){
            $values |= AbilityLayer::FLYING;
        }

        if(!$mode->hasCollision()){
            $values |= AbilityLayer::NO_CLIP;
        }

        if($mode->isInvulnerable()){
            $values |= AbilityLayer::INVULNERABLE;
        }

        if($mode->hasInstantBuild()){
            $values |= AbilityLayer::INSTANT_BUILD;
        }

        if($mode->allowsBuilding()){
            $values |= AbilityLayer::BUILD | AbilityLayer::MINE;
        }

        if($mode->allowsInteraction()){
            $values |= AbilityLayer::DOORS_AND_SWITCHES | AbilityLayer::OPEN_CONTAINERS | AbilityLayer::ATTACK_PLAYERS | AbilityLayer::ATTACK_MOBS;
        }

        $level = $player->getBedrockPermissionLevel();
        $op = $level === BedrockPermissionLevel::OPERATOR;

        if($op){
            $values |= AbilityLayer::OPERATOR_COMMANDS | AbilityLayer::TELEPORT;
        }

        return UpdateAbilitiesPacket::create(new AbilityData(
            $player->getId(),
            $level->value,
            $op ? AbilityData::COMMAND_PERMISSION_OPERATOR : AbilityData::COMMAND_PERMISSION_NORMAL,
            [new AbilityLayer(AbilityLayer::TYPE_BASE, AbilityLayer::ALL, $values, AbilityLayer::DEFAULT_FLY_SPEED, AbilityLayer::DEFAULT_VERTICAL_FLY_SPEED, AbilityLayer::DEFAULT_WALK_SPEED)]
        ));
    }

    public function sendOwnMetadata() : void{
        if($this->player !== null){
            $this->sendHumanMetadata($this->player);
        }
    }

    public function sendHumanMetadata(Human $human) : void{
        $metadata = self::createHumanMetadata($human);

        if($human instanceof Player && $human === $this->player){
            $position = $human->getLastDeathWorldName() === $human->getWorld()->getFolderName() ? $human->getLastDeathPosition() : null;
            $metadata->setBlockPosition(EntityMetadata::KEY_PLAYER_LAST_DEATH_POSITION, $position?->getFloorX() ?? 0, $position?->getFloorY() ?? 0, $position?->getFloorZ() ?? 0);
            $metadata->setInt(EntityMetadata::KEY_PLAYER_LAST_DEATH_DIMENSION, $position !== null ? $human->getLastDeathDimension()->value : 0);
            $metadata->setByte(EntityMetadata::KEY_PLAYER_HAS_DIED, $position !== null ? 1 : 0);
        }

        $this->sendDataPacket(SetActorDataPacket::create($human->getId(), $metadata, $this->server->getCurrentTick()));
    }

    public function sendEffect(int $event, EffectInstance $effect) : void{
        if($this->player !== null){
            $this->sendDataPacket(MobEffectPacket::create($this->player->getId(), $event, $effect->getEffect()->value, $effect->getAmplifier(), $effect->isVisible(), $effect->getDuration(), $effect->isAmbient(), $this->server->getCurrentTick()));
        }
    }

    public function sendHealth() : void{
        if($this->player !== null && $this->state >= self::STATE_SPAWNING && $this->state <= self::STATE_IN_GAME){
            $this->sendDataPacket(new SetHealthPacket((int) ceil($this->player->getHealth())));
        }
    }

    private function handleLatencyResponse(NetworkStackLatencyPacket $packet) : void{
        $timestamp = $this->latencyTimestamp;

        // Some Bedrock clients echo the timestamp in nanoseconds.
        if($timestamp === null || $packet->needsResponse ||
            ($packet->timestamp !== $timestamp && $packet->timestamp !== $timestamp * 1_000_000)){
            return;
        }

        $elapsed = hrtime(true) - $this->latencySentAt;
        $this->latencyTimestamp = null;
        $this->latencyMs = $elapsed <= self::LATENCY_TIMEOUT_NS ? intdiv($elapsed, 1_000_000) : null;
    }

    public function sendAttributes() : void{
        $player = $this->player;

        if($player === null){
            return;
        }

        $attributes = [
            new Attribute(Attribute::HEALTH, 0.0, $player->getMaxHealth(), (float) ceil($player->getHealth()), 20.0),
            new Attribute(Attribute::ABSORPTION, 0.0, PHP_FLOAT_MAX, (float) ceil($player->getAbsorption()), 0.0),
            new Attribute(Attribute::HUNGER, 0.0, Player::MAX_FOOD, $player->getFood(), Player::MAX_FOOD),
            new Attribute(Attribute::SATURATION, 0.0, Player::MAX_FOOD, $player->getSaturation(), Player::DEFAULT_SATURATION),
            new Attribute(Attribute::EXHAUSTION, 0.0, 5.0, $player->getExhaustion(), 0.0),
            new Attribute(Attribute::EXPERIENCE, 0.0, 1.0, $player->getXpProgress(), 0.0),
            new Attribute(Attribute::EXPERIENCE_LEVEL, 0.0, Player::MAX_XP_LEVEL, $player->getXpLevel(), 0.0)
        ];
        $speed = $player->getMovementSpeed();

        // The client applies its sprint modifier to this attribute.
        if($speed !== $this->lastMovementSpeed){
            $attributes[] = new Attribute(Attribute::MOVEMENT_SPEED, 0.0, PHP_FLOAT_MAX, $speed, Player::DEFAULT_MOVEMENT_SPEED);
            $this->lastMovementSpeed = $speed;
        }

        $this->sendDataPacket(UpdateAttributesPacket::create($player->getId(), $attributes, $this->server->getCurrentTick()));
    }

    public function sendAvailableCommands() : void{
        $this->commandSoftEnums = [];

        if($this->player === null || !$this->player->areCommandsEnabled()){
            return;
        }

        $packet = CommandDataAdapter::createAvailableCommands($this->server->getCommandMap(), $this->player);

        foreach($packet->softEnums as $enum){
            $this->commandSoftEnums[$enum->name] = true;
        }

        $this->sendDataPacket($packet);
    }

    public function sendSoftEnumUpdate(UpdateSoftEnumPacket $packet) : void{
        if(isset($this->commandSoftEnums[$packet->enumName])){
            $this->sendDataPacket($packet);
        }
    }

    public function sendMessage(string $message) : void{
        if($message !== ""){
            $this->sendDataPacket(TextPacket::raw($message));
        }
    }

    /**
     * @param list<string> $parameters
     */
    public function sendTranslation(string $message, array $parameters = []) : void{
        $this->sendDataPacket(TextPacket::translation($message, $parameters));
    }

    /**
     * Adds players to this client's player list. A player's entry must arrive before it is spawned.
     *
     * @param list<Player> $players
     */
    public function sendPlayerListAdd(array $players) : void{
        $entries = [];

        foreach($players as $player){
            $entries[] = PlayerListEntry::add($player->getUuid(), $player->getId(), $player->getName(), $player->getXuid(), $player->getDeviceOs(), $player->getSkin());
        }

        if($entries !== []){
            $this->sendDataPacket(PlayerListPacket::create($entries));
        }
    }

    /**
     * @param list<Player> $players
     */
    public function sendPlayerListRemove(array $players) : void{
        $entries = [];

        foreach($players as $player){
            $entries[] = PlayerListEntry::remove($player->getUuid());
        }

        if($entries !== []){
            $this->sendDataPacket(PlayerListPacket::create($entries));
        }
    }

    /**
     * Makes an entity appear for this client. Called by Entity::spawnTo().
     */
    public function spawnEntity(Entity $entity) : void{
        if($entity instanceof ItemEntity){
            $this->spawnItemEntity($entity);
            return;
        }

        if($entity instanceof Vehicle){
            $this->spawnVehicle($entity);
            return;
        }

        if($entity instanceof LeashKnot){
            $position = $entity->getPosition();
            $packet = new AddActorPacket();
            $packet->actorRuntimeId = $entity->getId();
            $packet->type = $entity->getNetworkTypeId();
            $packet->x = $position->x;
            $packet->y = $position->y;
            $packet->z = $position->z;
            $packet->metadata->setFloat(EntityMetadata::KEY_SCALE, 1.0);
            $packet->metadata->setFloat(EntityMetadata::KEY_WIDTH, $entity->getWidth());
            $packet->metadata->setFloat(EntityMetadata::KEY_HEIGHT, $entity->getHeight());
            $this->sendDataPacket($packet);

            if($this->player !== null){
                foreach($entity->getLeashedMobs() as $mob){
                    if(isset($mob->getViewers()[$this->player->getId()])){
                        $this->sendDataPacket(SetActorDataPacket::create($mob->getId(), $mob->createMetadata(), $entity->getWorld()->getCurrentTick()));
                    }
                }
            }

            return;
        }

        if($entity instanceof Painting){
            $position = $entity->getPosition();
            $this->sendDataPacket(AddPaintingPacket::create($entity->getId(), $position->x, $position->y, $position->z, Facing::toLegacyDirection($entity->getFacing()), $entity->getMotive()->value));
            return;
        }

        if($entity instanceof ThrownPotion || $entity instanceof AreaEffectCloud){
            $this->spawnActor($entity);
            return;
        }

        if($entity instanceof Mob){
            $this->spawnMob($entity);
            return;
        }

        if($entity instanceof LightningBolt || $entity instanceof FallingBlock || $entity instanceof PrimedTNT || $entity instanceof Projectile ||
            $entity instanceof FireworkRocket || $entity instanceof ExperienceOrb || $entity instanceof NPC){
            $this->spawnBlockActor($entity);
            return;
        }

        if(!$entity instanceof Human){
            return; //TODO: AddActorPacket for other entities
        }

        $eyes = $entity->getEyePosition();

        $packet = new AddPlayerPacket();
        $packet->uuid = $entity->getUuid();
        $packet->username = $entity->getNameTag();
        $packet->actorRuntimeId = $entity->getId();
        $packet->x = $eyes->x;
        $packet->y = $eyes->y;
        $packet->z = $eyes->z;
        $packet->pitch = $entity->getPitch();
        $packet->yaw = $entity->getYaw();
        $packet->headYaw = $entity->getYaw();
        $packet->metadata = self::createHumanMetadata($entity);

        if($entity instanceof Player){
            $packet->gameMode = $entity->getGameMode()->value;
            $packet->buildPlatform = $entity->getDeviceOs();
            $packet->heldItem = $this->toItemInstance($entity->getInventory()->getItemInHand());
        }

        $this->sendDataPacket($packet);

        if($entity instanceof Player){
            $emotes = $entity->getEquippedEmotes();

            if($emotes !== []){
                $this->sendDataPacket(EmoteListPacket::create($entity->getId(), $emotes));
            }

            $this->sendArmor($entity);

            if(!$entity->getOffHandInventory()->isSlotEmpty(0)){
                $this->sendOffHandItem($entity);
            }

            $vehicle = $entity->getVehicle();

            if($vehicle !== null && $this->player !== null && isset($vehicle->getViewers()[$this->player->getId()])){
                $vehicle->sendLinksTo($this->player);
            }
        }
    }

    private function spawnVehicle(Vehicle $vehicle) : void{
        $position = $vehicle->getPosition();
        $motion = $vehicle->getMotion();
        $packet = new AddActorPacket();

        $packet->actorRuntimeId = $vehicle->getId();
        $packet->type = $vehicle->getNetworkTypeId();
        $packet->x = $position->x;
        $packet->y = $position->y + $vehicle->getNetworkOffset();
        $packet->z = $position->z;
        $packet->motionX = $motion->x;
        $packet->motionY = $motion->y;
        $packet->motionZ = $motion->z;
        $packet->yaw = $vehicle->getYaw();
        $packet->metadata = $vehicle->createMetadata();

        $this->sendDataPacket($packet);

        if($this->player !== null){
            $vehicle->sendLinksTo($this->player);
        }
    }

    private function spawnItemEntity(ItemEntity $entity) : void{
        $position = $entity->getPosition();
        $motion = $entity->getMotion();

        $metadata = new EntityMetadata();
        $metadata->setFlag(EntityMetadata::FLAG_HAS_GRAVITY);
        $metadata->setFlag(EntityMetadata::FLAG_HAS_COLLISION);
        $metadata->setLong(EntityMetadata::KEY_FLAGS_TWO, 0);
        $metadata->setFloat(EntityMetadata::KEY_WIDTH, ItemEntity::SIZE);
        $metadata->setFloat(EntityMetadata::KEY_HEIGHT, ItemEntity::SIZE);
        $metadata->setFloat(EntityMetadata::KEY_SCALE, 1.0);

        $packet = new AddItemActorPacket();
        $packet->actorRuntimeId = $entity->getId();
        $packet->item = $this->toItemInstance($entity->getItem());
        $packet->x = $position->x;
        $packet->y = $position->y;
        $packet->z = $position->z;
        $packet->motionX = $motion->x;
        $packet->motionY = $motion->y;
        $packet->motionZ = $motion->z;
        $packet->metadata = $metadata;

        $this->sendDataPacket($packet);
    }

    private function spawnActor(ThrownPotion|AreaEffectCloud $entity) : void{
        $position = $entity->getPosition();
        $motion = $entity instanceof ThrownPotion ? $entity->getMotion() : Vector3::zero();

        $packet = new AddActorPacket();
        $packet->actorRuntimeId = $entity->getId();
        $packet->type = $entity->getNetworkTypeId();
        $packet->x = $position->x;
        $packet->y = $position->y;
        $packet->z = $position->z;
        $packet->motionX = $motion->x;
        $packet->motionY = $motion->y;
        $packet->motionZ = $motion->z;
        $packet->pitch = $entity->getPitch();
        $packet->yaw = $entity->getYaw();
        $packet->metadata = self::createActorMetadata($entity);

        $this->sendDataPacket($packet);
    }

    /**
     * Actors that carry their own metadata.
     */
    private function spawnBlockActor(LightningBolt|FallingBlock|PrimedTNT|Projectile|FireworkRocket|ExperienceOrb|NPC $entity) : void{
        $position = $entity->getPosition();
        $motion = $entity instanceof NPC ? Vector3::zero() : $entity->getMotion();

        $packet = new AddActorPacket();
        $packet->actorRuntimeId = $entity->getId();
        $packet->type = $entity->getNetworkTypeId();
        $packet->x = $position->x;
        $packet->y = $position->y + $entity->getNetworkOffset();
        $packet->z = $position->z;
        $packet->motionX = $motion->x;
        $packet->motionY = $motion->y;
        $packet->motionZ = $motion->z;
        $packet->pitch = $entity->getPitch();
        $packet->yaw = $entity->getYaw();
        $packet->metadata = $entity->createMetadata();

        if($entity instanceof Projectile){
            [$packet->intProperties, $packet->floatProperties] = EntityProperties::encode($packet->type, $entity->getSyncedProperties());
        }

        $this->sendDataPacket($packet);
    }

    private function spawnMob(Mob $mob) : void{
        $position = $mob->getPosition();

        $packet = new AddActorPacket();
        $packet->actorRuntimeId = $mob->getId();
        $packet->type = $mob->getNetworkTypeId();
        $packet->x = $position->x;
        $packet->y = $position->y;
        $packet->z = $position->z;
        $packet->pitch = $mob->getPitch();
        $packet->yaw = $mob->getYaw();
        $packet->headYaw = $mob->getHeadYaw();
        $packet->metadata = $mob->createMetadata();
        [$packet->intProperties, $packet->floatProperties] = EntityProperties::encode($mob->getNetworkTypeId(), $mob->getSyncedProperties());

        $this->sendDataPacket($packet);

        if($mob instanceof Rideable && $this->player !== null){
            $mob->sendLinksTo($this->player);
        }

        $vehicle = $mob->getVehicle();

        if($vehicle !== null && $this->player !== null && isset($vehicle->getViewers()[$this->player->getId()])){
            $vehicle->sendLinksTo($this->player);
        }

        $held = $mob->getHeldItem();

        if($held !== null){
            $this->sendDataPacket(MobEquipmentPacket::create($mob->getId(), $this->toItemInstance($held), 0, InventoryContentPacket::WINDOW_INVENTORY));
        }

        $offhand = $mob->getOffhandItem();

        if($offhand !== null){
            $this->sendDataPacket(MobEquipmentPacket::create($mob->getId(), $this->toItemInstance($offhand), 0, InventoryContentPacket::WINDOW_OFFHAND));
        }

        if($mob->getHeadItem() !== null){
            $this->sendMobHeadItem($mob);
        }
    }

    /**
     * Sends an entity's metadata again, for the ones whose looks change (an effect cloud shrinking).
     */
    public function sendEntityMetadata(ThrownPotion|AreaEffectCloud $entity) : void{
        $this->sendDataPacket(SetActorDataPacket::create($entity->getId(), self::createActorMetadata($entity), $this->server->getCurrentTick()));
    }

    private static function createActorMetadata(ThrownPotion|AreaEffectCloud $entity) : EntityMetadata{
        $metadata = new EntityMetadata();
        $metadata->setLong(EntityMetadata::KEY_FLAGS_TWO, 0);
        $metadata->setFloat(EntityMetadata::KEY_SCALE, 1.0);
        $metadata->setLong(EntityMetadata::KEY_OWNER, $entity->getOwner()?->getId() ?? -1);

        if($entity instanceof ThrownPotion){
            $metadata->setFlag(EntityMetadata::FLAG_HAS_GRAVITY);
            $metadata->setFlag(EntityMetadata::FLAG_HAS_COLLISION);
            $metadata->setFloat(EntityMetadata::KEY_WIDTH, 0.25);
            $metadata->setFloat(EntityMetadata::KEY_HEIGHT, 0.25);
            $metadata->setShort(EntityMetadata::KEY_AUX_VALUE_DATA, $entity->getPotionMeta());
            return $metadata;
        }

        //the cloud is shrunk by the server, the client is told not to do it on its own
        $metadata->setFloat(EntityMetadata::KEY_WIDTH, $entity->getRadius() * 2);
        $metadata->setFloat(EntityMetadata::KEY_HEIGHT, AreaEffectCloud::HEIGHT);
        $metadata->setFloat(EntityMetadata::KEY_CLOUD_RADIUS, $entity->getRadius());
        $metadata->setInt(EntityMetadata::KEY_CLOUD_WAITING, AreaEffectCloud::WAIT_TICKS);
        $metadata->setInt(EntityMetadata::KEY_CLOUD_DURATION, 2147483647);
        $metadata->setFloat(EntityMetadata::KEY_CLOUD_RADIUS_PER_TICK, 0.0);
        $metadata->setFloat(EntityMetadata::KEY_CLOUD_RADIUS_ON_PICKUP, 0.0);
        $metadata->setInt(EntityMetadata::KEY_CLOUD_PICKUP_COUNT, 0);
        $metadata->setInt(EntityMetadata::KEY_EFFECT_COLOR, -16777216 | Potion::getColor($entity->getPotionMeta()));
        $metadata->setByte(EntityMetadata::KEY_EFFECT_AMBIENCE, 0);

        return $metadata;
    }

    public function despawnEntity(Entity $entity) : void{
        if($this->npcDialogue === $entity){
            $this->closeNpcDialogue();
        }

        $this->sendDataPacket(RemoveActorPacket::create($entity->getId()));
    }

    public function moveEntity(Entity $entity, bool $teleport = false) : void{
        $position = $entity->getPosition();
        $flags = $teleport ? MoveActorAbsolutePacket::FLAG_TELEPORT : 0;

        if($entity->isOnGroundForMovement()){
            $flags |= MoveActorAbsolutePacket::FLAG_ON_GROUND;
        }

        $headYaw = $entity instanceof Mob ? $entity->getHeadYaw() : $entity->getYaw();

        $this->sendDataPacket(MoveActorAbsolutePacket::create($entity->getId(), $position->x, $position->y + $entity->getNetworkOffset(), $position->z, $entity->getPitch(), $entity->getYaw(), $headYaw, $flags));
    }

    /**
     * Whether the client has been sent this chunk (and so can see entities in it).
     */
    public function hasChunk(int $chunkX, int $chunkZ) : bool{
        return isset($this->sentChunks[$chunkX . ":" . $chunkZ]);
    }

    public function sendActorEvent(Entity $entity, int $event, int $data = 0) : void{
        $this->sendDataPacket(ActorEventPacket::create($entity->getId(), $event, $data));
    }

    public function sendTickingAreasLoadStatus(bool $waitingForPreload) : bool{
        if($this->state < self::STATE_SPAWNING || $this->state > self::STATE_IN_GAME || $this->player === null){
            return false;
        }

        $this->sendDataPacket(new TickingAreasLoadStatusPacket($waitingForPreload));
        return true;
    }

    public function onTeleport(bool $worldChanged) : void{
        $this->closeNpcDialogue();

        if($worldChanged){
            $this->inventoryManager?->closeVirtualContainer();
            $this->player?->updateCursorItemDrag(false);
            $this->forgetChunks();

            if($this->player !== null && $this->player->getWorld()->getDimension() !== $this->dimension){
                $this->changeDimension();
            }elseif($this->player !== null){
                $world = $this->player->getWorld();
                $this->sendDataPackets([
                    SetTimePacket::create($world->getTime()),
                    new SyncWorldClocksPacket(WorldClockOperation::SYNC_STATE, [$world->getWorldClockState()])
                ]);
            }

            $this->sendSpawnPositions();
            $this->sendOwnMetadata();

            if($this->player !== null && $this->lodestoneTrackingIds !== []){
                $lodestones = $this->server->getLodestones();

                foreach($this->lodestoneTrackingIds as $id => $_){
                    $this->sendDataPacket($lodestones->getPacket($this->player->getWorld(), $id));
                }
            }
        }

        $this->sendTeleport();
        $this->updateChunkQueue(true);
    }

    private function changeDimension() : void{
        $player = $this->player;

        if($player === null){
            return;
        }

        $world = $player->getWorld();
        $this->dimension = $world->getDimension();
        $this->changingDimensionSince = $this->server->getCurrentTick();
        $eyes = $player->getEyePosition();

        $status = new PlayStatusPacket();
        $status->status = PlayStatusPacket::PLAYER_SPAWN;

        $this->sendDataPackets([
            ChangeDimensionPacket::create($this->dimension->value, $eyes->x, $eyes->y, $eyes->z, false, ++$this->loadingScreenId),
            $status,
            PlayerActionPacket::create($player->getId(), PlayerActionPacket::ACTION_DIMENSION_CHANGE_DONE),
            SetTimePacket::create($world->getTime()),
            new SyncWorldClocksPacket(WorldClockOperation::SYNC_STATE, [$world->getWorldClockState()])
        ]);

        $this->sendWeather($world);
    }

    private function handleAnvilDamage(AnvilDamagePacket $packet) : void{
        $player = $this->player;
        $window = $this->inventoryManager?->getWindow();

        if($player === null || $player->isDead() || $window?->getType() !== ContainerWindow::TYPE_ANVIL ||
            !$window->isAt($packet->x, $packet->y, $packet->z)){
            return;
        }

        //Bedrock can report wear from its local anvil screen. The accepted item stack request handles wear.
        $world = $player->getWorld();

        if($world->isChunkLoaded($packet->x >> 4, $packet->z >> 4)){
            $this->sendBlock($packet->x, $packet->y, $packet->z, $world->getBlock($packet->x, $packet->y, $packet->z));
        }
    }

    private function handleLoadingScreen(ServerboundLoadingScreenPacket $packet) : void{
        if($this->changingDimensionSince !== null && $packet->type === ServerboundLoadingScreenPacket::TYPE_END &&
            ($packet->loadingScreenId === null || $packet->loadingScreenId === $this->loadingScreenId)){
            $this->changingDimensionSince = null;
            $this->player?->resendClientControls();
        }
    }

    /**
     * Whether the client still shows the loading screen of a dimension change. It stops counting
     * after a while in case the client never says it is done.
     */
    public function isChangingDimension() : bool{
        if($this->changingDimensionSince !== null && $this->server->getCurrentTick() - $this->changingDimensionSince > self::LOADING_SCREEN_TIMEOUT){
            $this->changingDimensionSince = null;
        }

        return $this->changingDimensionSince !== null;
    }

    public function sendWeather(World $world) : void{
        $weather = $world->getWeather();
        $rain = $world->getDimension()->hasWeather() && $weather->isRaining();
        $thunder = $rain && $weather->isThundering();

        $this->sendDataPackets([
            LevelEventPacket::create($rain ? LevelEvent::START_RAINING : LevelEvent::STOP_RAINING, 0, 0, 0, $rain ? 65535 : 0),
            LevelEventPacket::create($thunder ? LevelEvent::START_THUNDERSTORM : LevelEvent::STOP_THUNDERSTORM, 0, 0, 0, $thunder ? 65535 : 0)
        ]);
    }

    private function sendTeleport() : void{
        $player = $this->player;

        if($player === null){
            return;
        }

        $eyes = $player->getEyePosition();

        $this->pendingTeleport = $player->getPosition();
        $this->pendingTeleportTick = $this->server->getCurrentTick();

        $this->sendDataPacket(MovePlayerPacket::teleport($player->getId(), $eyes->x, $eyes->y, $eyes->z, $player->getPitch(), $player->getYaw(), MovePlayerPacket::TELEPORT_CAUSE_UNKNOWN, $this->server->getCurrentTick()));
    }

    public function sendSpawnPositions() : void{
        $player = $this->player;

        if($player === null){
            return;
        }

        $worldSpawn = $player->getWorld()->getOverworld()->getSpawnPosition();
        [$spawnWorld, $playerSpawn] = $player->getSpawnLocation();

        $own = SetSpawnPositionPacket::create(SetSpawnPositionPacket::TYPE_PLAYER_SPAWN, $playerSpawn->getFloorX(), $playerSpawn->getFloorY(), $playerSpawn->getFloorZ());
        $own->dimension = $spawnWorld->getDimension()->value;

        $this->sendDataPackets([
            SetSpawnPositionPacket::create(SetSpawnPositionPacket::TYPE_WORLD_SPAWN, $worldSpawn->getFloorX(), $worldSpawn->getFloorY(), $worldSpawn->getFloorZ()),
            $own
        ]);
    }

    /**
     * @param list<string> $parameters
     */
    public function onDeath(string $cause, array $parameters) : void{
        $player = $this->player;

        if($player === null){
            return;
        }

        $this->closeNpcDialogue();
        $this->inventoryManager?->closeVirtualContainer();
        [, $spawn] = $player->getSpawnLocation();

        $this->sendOwnMetadata();
        $this->sendDataPackets([
            DeathInfoPacket::create($cause, $parameters),
            RespawnPacket::create($spawn->x, $spawn->y + $player->getEyeHeight(), $spawn->z, RespawnPacket::STATE_SEARCHING_FOR_SPAWN, $player->getId())
        ]);
    }

    public function onRespawn() : void{
        $player = $this->player;

        if($player === null){
            return;
        }

        $eyes = $player->getEyePosition();

        $this->sendDataPacket(RespawnPacket::create($eyes->x, $eyes->y, $eyes->z, RespawnPacket::STATE_READY_TO_SPAWN, $player->getId()));
        $this->lastMovementSpeed = null;
        $this->sendAttributes();
        $this->sendAbilities();
        $this->sendAdventureSettings();
        $this->sendHealth();
        $this->sendOwnMetadata();
        $player->resendClientControls();
    }

    private static function createHumanMetadata(Human $human) : EntityMetadata{
        $metadata = new EntityMetadata();

        foreach([EntityMetadata::FLAG_HAS_GRAVITY,
            EntityMetadata::FLAG_CAN_CLIMB,
            EntityMetadata::FLAG_HAS_COLLISION,
            EntityMetadata::FLAG_SHOW_NAME,
            EntityMetadata::FLAG_ALWAYS_SHOW_NAME
        ] as $flag){
            $metadata->setFlag($flag);
        }

        $metadata->setFlag(EntityMetadata::FLAG_ON_FIRE, $human->isOnFire());
        $metadata->setFlag(EntityMetadata::FLAG_BREATHING, $human->isBreathing());
        $metadata->setFlag(EntityMetadata::FLAG_USING_ITEM, $human->isUsingItem());
        $metadata->setFlag(EntityMetadata::FLAG_DAMAGE_NEARBY_MOBS, $human instanceof Player && $human->getItemUser()->isRiptiding());
        $metadata->setLong(EntityMetadata::KEY_FLAGS_TWO, 0);
        $bed = $human instanceof Player ? $human->getSleepingPosition() : null;

        if($bed !== null){
            $metadata->setByte(EntityMetadata::KEY_PLAYER_FLAGS, 1 << EntityMetadata::PLAYER_FLAG_SLEEPING);
            $metadata->setBlockPosition(EntityMetadata::KEY_PLAYER_BED_POSITION, $bed->getFloorX(), $bed->getFloorY(), $bed->getFloorZ());
        }else{
            $metadata->setByte(EntityMetadata::KEY_PLAYER_FLAGS, 0);
        }

        $vehicle = $human instanceof Player ? $human->getVehicle() : null;

        if($vehicle !== null){
            $seat = $vehicle->getSeat($human);
            $lock = $vehicle->getRiderRotationLock();
            $metadata->setFlag(EntityMetadata::FLAG_RIDING);
            $metadata->setVector3(EntityMetadata::KEY_RIDER_SEAT_POSITION, $seat->x, $seat->y + Vehicle::PLAYER_SEAT_LIFT, $seat->z);
            $metadata->setByte(EntityMetadata::KEY_RIDER_ROTATION_LOCKED, $lock === null ? 0 : 1);

            if($lock !== null){
                $metadata->setFloat(EntityMetadata::KEY_RIDER_MAX_ROTATION, $lock);
                $metadata->setFloat(EntityMetadata::KEY_RIDER_MIN_ROTATION, -$lock);
            }

            $metadata->setFloat(EntityMetadata::KEY_RIDER_SEAT_ROTATION_OFFSET, $vehicle->getRiderRotationOffset());
        }

        $metadata->setString(EntityMetadata::KEY_NAME, $human->getNameTag());
        $metadata->setByte(EntityMetadata::KEY_ALWAYS_SHOW_NAME_TAG, 1);
        $metadata->setFloat(EntityMetadata::KEY_WIDTH, Human::WIDTH);
        $metadata->setFloat(EntityMetadata::KEY_HEIGHT, $human->getHeight());
        $metadata->setFloat(EntityMetadata::KEY_SCALE, 1.0);
        $metadata->setShort(EntityMetadata::KEY_AIR_SUPPLY, $human->getAir());
        $metadata->setShort(EntityMetadata::KEY_AIR_SUPPLY_MAX, Human::MAX_AIR);
        $metadata->setByte(EntityMetadata::KEY_COLOR_INDEX, 0);

        if($human instanceof Player){
            $metadata->setFlag(EntityMetadata::FLAG_GLIDING, $human->isGliding());
            $metadata->setFlag(EntityMetadata::FLAG_SNEAKING, $human->isSneaking());
            $metadata->setFlag(EntityMetadata::FLAG_BLOCKING, $human->isBlocking());
            $metadata->setFlag(EntityMetadata::FLAG_TRANSITION_BLOCKING, $human->isShieldTransitioning());
            $metadata->setFlag(EntityMetadata::FLAG_SPRINTING, $human->isSprinting());
            $metadata->setFlag(EntityMetadata::FLAG_SWIMMING, $human->isSwimming());
            $metadata->setString(EntityMetadata::KEY_INTERACT_TEXT, $human->getInteractText());
        }

        $human->getEffects()->writeMetadata($metadata);
        return $metadata;
    }

    private function handleMobEquipment(MobEquipmentPacket $packet) : void{
        $player = $this->player;

        if($player === null || $this->state !== self::STATE_IN_GAME || $packet->actorRuntimeId !== $player->getId()){
            return;
        }

        if($packet->windowId === InventoryContentPacket::WINDOW_INVENTORY){
            $this->selectHotbarSlot($player, $packet->hotbarSlot);
        }
    }

    private function selectHotbarSlot(Player $player, int $slot) : bool{
        $inventory = $player->getInventory();
        if($slot < 0 || $slot >= PlayerInventory::HOTBAR_SIZE){
            return false;
        }

        if($slot === $inventory->getHeldSlot()){
            return true;
        }

        $event = new PlayerItemHeldEvent($player, $slot, $inventory->getItem($slot));
        $event->call();

        if($event->isCancelled()){
            $this->sendDataPacket(PlayerHotbarPacket::create($inventory->getHeldSlot()));
            return false;
        }

        $player->getItemUser()->cancelUse();
        $inventory->setHeldSlot($slot);
        return true;
    }

    private function handlePlayerAction(PlayerActionPacket $packet) : void{
        if($packet->action === PlayerActionPacket::ACTION_STOP_SLEEPING){
            $this->player?->wake();
            return;
        }

        $player = $this->player;
        if($player !== null && !$player->isDead() && $packet->actorRuntimeId === $player->getId()){
            if($packet->action === PlayerActionPacket::ACTION_SWAP_OFFHAND){
                $this->swapOffhand();
            }else{
                $this->handleBlockAction($player, $packet->action, $packet->x, $packet->y, $packet->z, $packet->face);
            }
        }
    }

    private function swapOffhand() : void{
        $player = $this->player;
        $tick = $this->server->getCurrentTick();

        if($this->state !== self::STATE_IN_GAME || $player === null || $player->isDead() ||
            !$player->getGameMode()->allowsInteraction() || $this->lastOffhandSwapTick === $tick){
            return;
        }

        $this->lastOffhandSwapTick = $tick;
        $inventory = $player->getInventory();
        $offhand = $player->getOffHandInventory();
        $held = $inventory->getItemInHand();

        if(!ItemStackRequestHandler::canEquipOffhand($held)){
            $this->inventoryManager?->sendSlot($inventory, $inventory->getHeldSlot());
            $this->inventoryManager?->sendSlot($offhand, 0);
            return;
        }

        $player->getItemUser()->cancelUse();
        $inventory->setItemInHand($offhand->getItem(0));
        $offhand->setItem(0, $held);
    }

    public function showNpcDialogue(NPC $npc) : bool{
        $player = $this->player;
        $position = $npc->getPosition();

        if($this->state !== self::STATE_IN_GAME || $player === null || $player->isDead() || $npc->isClosed() ||
            $npc->getWorld() !== $player->getWorld() || !$this->hasChunk($position->getChunkX(), $position->getChunkZ())){
            return false;
        }

        $npc->spawnTo($player);

        if(!isset($npc->getViewers()[$player->getId()])){
            return false;
        }

        $buttons = [];

        foreach($npc->getButtons() as $label){
            $buttons[] = ["button_name" => $label, "data" => [], "mode" => 0, "text" => "", "type" => 1];
        }

        $actions = json_encode($buttons, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        $this->closeNpcDialogue();
        $this->npcDialogue = $npc;
        $sceneName = "raspberryx_" . ++$this->npcDialogueId;
        $this->sendDataPacket(new NpcDialoguePacket($npc->getId(), NpcDialoguePacket::OPEN, $npc->getDialogue(), $sceneName, $npc->getNameTag(), $actions));
        return true;
    }

    public function closeNpcDialogue() : void{
        $npc = $this->npcDialogue;
        $this->npcDialogue = null;

        if($npc !== null){
            $this->sendDataPacket(new NpcDialoguePacket($npc->getId(), NpcDialoguePacket::CLOSE));
        }
    }

    private function handleNpcRequest(NpcRequestPacket $packet) : void{
        $player = $this->player;
        $npc = $this->npcDialogue;

        if($player === null || $player->isDead() || $npc === null || $packet->npcRuntimeId !== $npc->getId() ||
            !isset($npc->getViewers()[$player->getId()]) ||
            ($packet->sceneName !== "" && $packet->sceneName !== ("raspberryx_" . $this->npcDialogueId))){
            return;
        }

        if($packet->requestType === NpcRequestPacket::EXECUTE_CLOSING_COMMANDS){
            $this->npcDialogue = null;
            $button = null;
        }elseif($packet->requestType === NpcRequestPacket::EXECUTE_ACTION && isset($npc->getButtons()[$packet->actionIndex])){
            $button = $packet->actionIndex;
            $this->closeNpcDialogue();
        }else{
            return;
        }

        new PlayerNpcDialogueResponseEvent($player, $npc, $button)->call();
    }

    private function handleInteract(InteractPacket $packet, bool $primaryReliable) : void{
        $player = $this->player;

        if($player === null || $this->state !== self::STATE_IN_GAME){
            return;
        }

        if($packet->action === InteractPacket::ACTION_OPEN_NPC){
            $target = $player->getWorld()->getEntity($packet->targetActorRuntimeId);

            if($target instanceof NPC){
                $this->interactWithNpc($player, $target);
            }

            return;
        }

        if($packet->action === InteractPacket::ACTION_MOUSE_OVER_ENTITY){
            $target = $player->getWorld()->getEntity($packet->targetActorRuntimeId);
            $player->setInteractText(match(true){
                $target instanceof Mob && $this->canInteractWith($player, $target) => $this->getMobInteractText($player, $target),
                $target instanceof LeashKnot && $this->canInteractWith($player, $target) => "action.interact.unleash",
                $target instanceof NPC && $this->canInteractWith($player, $target) => "action.interact.talk",
                $target instanceof Vehicle => $target->getInteractText($player),
                default => ""
            });
            return;
        }

        if($packet->action === InteractPacket::ACTION_LEAVE_VEHICLE){
            $vehicle = $player->getVehicle();

            if($vehicle !== null && $vehicle->getId() === $packet->targetActorRuntimeId){
                $vehicle->removePassenger($player, $packet->position === null ? null : new Vector3($packet->position[0], $packet->position[1] - $player->getEyeHeight(), $packet->position[2]));
            }

            return;
        }

        $vehicle = $player->getVehicle();

        if($packet->action === InteractPacket::ACTION_OPEN_INVENTORY && $vehicle instanceof CargoCarrier && $packet->targetActorRuntimeId === $vehicle->getId()){
            $vehicle->rummage($player);
            return;
        }

        if($packet->action === InteractPacket::ACTION_OPEN_INVENTORY && $this->inventoryManager?->getWindow()?->getType() === ContainerWindow::TYPE_HORSE){
            return;
        }

        if($primaryReliable && $packet->action === InteractPacket::ACTION_OPEN_INVENTORY && $vehicle instanceof Entity &&
            ($packet->targetActorRuntimeId === 0 || $packet->targetActorRuntimeId === $vehicle->getId() ||
                $packet->targetActorRuntimeId === $player->getId()) &&
            $this->inventoryManager?->canUseMountInventory($vehicle) && PlayerMountInventoryRequestEvent::hasHandlers()){
            $event = new PlayerMountInventoryRequestEvent($player, $vehicle);
            $event->call();
            $inventory = $event->getInventory();

            if($event->isCancelled()){
                return;
            }

            if($inventory !== null){
                if($player->getVehicle() === $vehicle){
                    $player->openMountInventory($vehicle, $inventory);
                }

                return;
            }
        }

        if($packet->action !== InteractPacket::ACTION_OPEN_INVENTORY || $packet->targetActorRuntimeId !== $player->getId()){
            return;
        }

        if($this->inventoryOpen || $this->inventoryManager?->hasVirtualContainerScreen() ||
            $this->inventoryManager?->getWindow() instanceof TradeWindow){
            return;
        }

        $this->inventoryOpen = true;
        $position = $player->getPosition();

        $this->sendDataPacket(ContainerOpenPacket::create(InventoryContentPacket::WINDOW_INVENTORY, ContainerOpenPacket::TYPE_INVENTORY, $position->getFloorX(), $position->getFloorY(), $position->getFloorZ(), -1));

        if($player->isAlive()){
            $player->awardAchievement(Achievements::OPEN_INVENTORY);
        }
    }

    private function handleContainerClose(ContainerClosePacket $packet) : void{
        if($this->player === null || $this->state !== self::STATE_IN_GAME){
            return;
        }

        $window = $this->inventoryManager?->getWindow();

        if($this->inventoryManager?->hasVirtualContainerScreen() &&
            ($window instanceof VirtualContainerWindow || $window?->getWindowId() !== $packet->windowId)){
            return;
        }

        if($window instanceof TradeWindow && $window->getWindowId() !== $packet->windowId){
            return;
        }

        if($packet->windowId === InventoryContentPacket::WINDOW_INVENTORY){
            $this->inventoryOpen = false;
        }elseif($window?->getWindowId() === $packet->windowId){
            $this->inventoryManager->closeWindow(false);
        }

        $this->player->moveUIItemsToInventory();

        $this->sendDataPacket(ContainerClosePacket::create($packet->windowId, $packet->windowId === InventoryContentPacket::WINDOW_INVENTORY ? 0 : $packet->type, false));
    }

    /**
     * Others see a player eat through the event its client sends.
     */
    private function handleActorEvent(ActorEventPacket $packet) : void{
        $player = $this->player;

        if($player === null || $this->state !== self::STATE_IN_GAME || $packet->actorRuntimeId !== $player->getId() || $packet->event !== ActorEventPacket::EATING_ITEM || !$player->getItemUser()->isUsing()){
            return;
        }

        foreach($player->getViewers() as $viewer){
            $viewer->getNetworkSession()->sendActorEvent($player, ActorEventPacket::EATING_ITEM, $packet->data);
        }
    }

    private function handleInventoryTransaction(InventoryTransactionPacket $packet) : void{
        $player = $this->player;
        $manager = $this->inventoryManager;

        if($player === null || $manager === null){
            return;
        }

        if($packet->type === InventoryTransactionPacket::TYPE_NORMAL){
            if($packet->actions !== []){
                try{
                    $this->handleHotbarDrop($player, $packet->actions);
                }catch(UnexpectedValueException $exception){
                    $this->server->getLogger()->debug("Rejected item drop of {$player->getName()}: " . $exception->getMessage());

                    foreach($packet->actions as $action){
                        if($action->sourceType === TransactionAction::SOURCE_CONTAINER && $action->windowId === InventoryContentPacket::WINDOW_INVENTORY && $action->slot < PlayerInventory::SIZE){
                            $manager->sendSlot($player->getInventory(), $action->slot);
                        }
                    }
                }
            }
        }elseif($packet->type === InventoryTransactionPacket::TYPE_MISMATCH){
            $manager->sendAll();
        }elseif($packet->useItem !== null && $packet->useItem->action === UseItemData::ACTION_BREAK_BLOCK){
            $this->finishBlockBreak($player, $packet->useItem);
        }elseif($packet->useItem !== null && $packet->useItem->action === UseItemData::ACTION_CLICK_BLOCK){
            $player->getBlockPlacer()->useItemOn($packet->useItem);
        }elseif($packet->useItem !== null && $packet->useItem->action === UseItemData::ACTION_CLICK_AIR){
            if($this->selectHotbarSlot($player, $packet->useItem->hotbarSlot)){
                $player->getItemUser()->useInAir($packet->useItem->triggerType === UseItemData::TRIGGER_SIMULATION_TICK);
            }
        }elseif($packet->releaseAction !== null){
            if($packet->releaseSlot === $player->getInventory()->getHeldSlot()){
                $player->getItemUser()->release($packet->releaseAction);
            }
        }elseif($packet->useItemOnEntity !== null){
            $this->handleUseItemOnEntity($player, $packet->useItemOnEntity);
        }

        $this->syncLegacySlots($player, $manager, $packet->legacySlots);
    }

    /**
     * @param array<int, list<int>> $legacySlots
     */
    private function syncLegacySlots(Player $player, InventoryManager $manager, array $legacySlots) : void{
        foreach($legacySlots as $containerId => $slots){
            foreach($slots as $slot){
                if($containerId === ContainerIds::OFFHAND){
                    $manager->sendSlot($player->getOffHandInventory(), 0);
                }elseif($containerId === ContainerIds::ARMOR && $slot < $player->getArmorInventory()->getSize()){
                    $manager->sendSlot($player->getArmorInventory(), $slot);
                }elseif($slot < PlayerInventory::SIZE && ($containerId === ContainerIds::INVENTORY || $containerId === ContainerIds::HOTBAR || $containerId === ContainerIds::COMBINED_HOTBAR_AND_INVENTORY)){
                    $manager->sendSlot($player->getInventory(), $slot);
                }
            }
        }
    }

    private function handleUseItemOnEntity(Player $player, UseItemOnEntityData $data) : void{
        $target = $player->getWorld()->getEntity($data->targetRuntimeId);

        if($target === null){
            return;
        }

        if($data->action === UseItemOnEntityData::ACTION_ATTACK){
            $player->attackEntity($target);
        }elseif($data->action === UseItemOnEntityData::ACTION_INTERACT && $target instanceof NPC){
            $this->interactWithNpc($player, $target);
        }elseif($data->action === UseItemOnEntityData::ACTION_INTERACT && $target instanceof Vehicle){
            if($player->isDead() || !$player->getGameMode()->allowsInteraction() || $target->distanceToBox($player->getEyePosition()) > Mob::INTERACT_REACH){
                return;
            }

            $target->interact($player);

            if($player->getVehicle() === $target){
                $player->setInteractText("");
            }
        }elseif($data->action === UseItemOnEntityData::ACTION_INTERACT && ($target instanceof Mob || $target instanceof LeashKnot) && $this->canInteractWith($player, $target)){
            $event = new PlayerInteractEntityEvent($player, $target, $player->getInventory()->getItemInHand());
            $event->call();

            if($event->isCancelled()){
                $this->resendHeldItem();
                return;
            }

            $handled = $target instanceof LeashKnot ? $target->interact($player) : ($target->onLeashInteract($player) ||
                $this->server->getCustomContent()->interactWithEntity($event) || $target->onInteract($player));

            if($handled){
                $player->swingArm(AnimatePacket::SWING_INTERACT);
                $player->setInteractText($target instanceof Mob ? $this->getMobInteractText($player, $target) : "");
            }
        }
    }

    private function getMobInteractText(Player $player, Mob $mob) : string{
        return $mob->getLeashInteractText($player) ?? $this->server->getCustomContent()->getEntityInteractText($mob->getNetworkTypeId()) ??
            $mob->getInteractText($player);
    }

    private function interactWithNpc(Player $player, NPC $npc) : void{
        if($this->npcDialogue === $npc || !$this->canInteractWith($player, $npc) || !isset($npc->getViewers()[$player->getId()])){
            return;
        }

        $event = new PlayerInteractEntityEvent($player, $npc, $player->getInventory()->getItemInHand());
        $event->call();

        if(!$event->isCancelled() && $this->npcDialogue !== $npc){
            $this->showNpcDialogue($npc);
        }
    }

    private function canInteractWith(Player $player, Mob|LeashKnot|NPC $target) : bool{
        return !$player->isDead() && !$target->isClosed() && (!$target instanceof Mob || $target->isAlive()) &&
            $player->getGameMode()->allowsInteraction() && $target->distanceToBox($player->getEyePosition()) <= Mob::INTERACT_REACH;
    }

    /**
     * @param list<TransactionAction> $actions
     *
     * @throws UnexpectedValueException
     */
    private function handleHotbarDrop(Player $player, array $actions) : void{
        if(count($actions) !== 2){
            throw new UnexpectedValueException("Expected 2 actions, got " . count($actions));
        }

        $slot = null;
        $count = 0;
        $expected = null;

        foreach($actions as $action){
            if($action->sourceType === TransactionAction::SOURCE_WORLD && $action->slot === 0 && $action->oldItem->isEmpty()){
                $count = $action->newItem->count;
            }elseif($action->sourceType === TransactionAction::SOURCE_CONTAINER && $action->windowId === InventoryContentPacket::WINDOW_INVENTORY && !$action->oldItem->isEmpty()){
                $slot = $action->slot;
                $expected = $action->oldItem;
            }else{
                throw new UnexpectedValueException("Unexpected action (source {$action->sourceType}, slot {$action->slot})");
            }
        }

        if($slot === null || $expected === null || $slot >= PlayerInventory::SIZE){
            throw new UnexpectedValueException("No inventory slot to drop from");
        }

        $item = $player->getInventory()->getItem($slot);
        $actual = $this->server->getItemTranslator()->toNetwork($item);

        if($count < 1 || $count > $item->getCount()){
            throw new UnexpectedValueException("Cannot drop {$count} items from a slot holding " . $item->getCount());
        }

        if($actual->networkId !== $expected->networkId || $actual->meta !== $expected->meta){
            throw new UnexpectedValueException("The slot holds a different item");
        }

        $event = new PlayerDropItemEvent($player, (clone $item)->setCount($count));
        $event->call();

        if($event->isCancelled()){
            $this->inventoryManager?->sendSlot($player->getInventory(), $slot);
            return;
        }

        $player->getInventory()->setItem($slot, (clone $item)->setCount($item->getCount() - $count));
        $player->dropItem($event->getItem())?->recordThrower($player);
    }

    public function sendHeldItem(Player $holder) : void{
        $inventory = $holder->getInventory();

        $this->sendDataPacket(MobEquipmentPacket::create($holder->getId(), $this->toItemInstance($inventory->getItemInHand()), $inventory->getHeldSlot(), InventoryContentPacket::WINDOW_INVENTORY));
    }

    public function sendMobEquipment(Mob $mob) : void{
        $this->sendDataPacket(MobEquipmentPacket::create($mob->getId(), $this->toItemInstance($mob->getHeldItem() ?? Item::air()), 0, InventoryContentPacket::WINDOW_INVENTORY));
        $this->sendDataPacket(MobEquipmentPacket::create($mob->getId(), $this->toItemInstance($mob->getOffhandItem() ?? Item::air()), 0, InventoryContentPacket::WINDOW_OFFHAND));
    }

    public function sendOffHandItem(Player $holder) : void{
        $this->sendDataPacket(MobEquipmentPacket::create($holder->getId(), $this->toItemInstance($holder->getOffHandInventory()->getItem(0)), 0, InventoryContentPacket::WINDOW_OFFHAND));
    }

    public function sendMobHeadItem(Mob $mob) : void{
        $empty = ItemInstance::empty();
        $this->sendDataPacket(MobArmorEquipmentPacket::create($mob->getId(), $this->toItemInstance($mob->getHeadItem() ?? Item::air()), $empty, $empty, $empty));
    }

    public function sendArmor(Player $wearer) : void{
        if(!$wearer->isArmorVisible()){
            $empty = ItemInstance::empty();
            $this->sendDataPacket(MobArmorEquipmentPacket::create($wearer->getId(), $empty, $empty, $empty, $empty));
            return;
        }

        $armor = $wearer->getArmorInventory();

        $this->sendDataPacket(MobArmorEquipmentPacket::create(
            $wearer->getId(),
            $this->toItemInstance($armor->getHelmet()),
            $this->toItemInstance($armor->getChestplate()),
            $this->toItemInstance($armor->getLeggings()),
            $this->toItemInstance($armor->getBoots())
        ));
    }

    public function toItemInstance(Item $item) : ItemInstance{
        return new ItemInstance(0, $this->server->getItemTranslator()->toNetwork($item));
    }

    private function handleRespawn(RespawnPacket $packet) : void{
        $player = $this->player;

        if($player === null || $this->state !== self::STATE_IN_GAME || $packet->state !== RespawnPacket::STATE_CLIENT_READY_TO_SPAWN){
            return;
        }

        if($packet->actorRuntimeId !== $player->getId()){
            throw new UnexpectedValueException("Respawn packet names entity {$packet->actorRuntimeId}, expected {$player->getId()}");
        }

        $player->respawn();
    }

    private function dispatchPlayerCommand(string $command, ?CommandOriginData $origin = null, bool $suppressOutput = false, bool $fromSettingsMenu = false) : void{
        $player = $this->player;

        if($player === null || $this->state !== self::STATE_IN_GAME || !$player->areCommandsEnabled()){
            return;
        }

        $event = new PlayerCommandEvent($player, ltrim($command, "/"), $fromSettingsMenu);
        $event->call();

        if($event->isCancelled()){
            return;
        }

        $feedback = $this->server->dispatchCommand($player, $event->getCommand(), false);

        if(!$suppressOutput){
            $this->sendCommandFeedback($feedback, $origin);
        }
    }

    /**
     * @param CommandOriginData|null $origin
     */
    public function sendCommandFeedback(CommandFeedback $feedback, ?CommandOriginData $origin = null) : void{
        if($this->player === null || $feedback->getMessages() === []){
            return;
        }

        if($origin === null){
            $origin = new CommandOriginData();
            $origin->uuid = $this->player->getUuid();
            $origin->playerActorUniqueId = $this->player->getId();
        }

        $messages = [];

        foreach($feedback->getMessages() as [$message, $success]){
            $messages[] = $message instanceof Translation
                ? new CommandOutputMessage($message->getKey(), $success, Translation::toClientParams($message->getParams(), $this->server->getLanguage()))
                : new CommandOutputMessage($message, $success);
        }

        $this->sendDataPacket(CommandOutputPacket::create($origin, $feedback->getSuccessCount(), $messages));
    }

    private function handlePermissionRequest(Player $requester, RequestPermissionsPacket $packet) : void{
        $target = array_find($this->server->getInGamePlayers(), static fn(Player $player) : bool => $player->getId() === $packet->targetUniqueId);

        if($target === null){
            return;
        }

        $operator = $packet->level === BedrockPermissionLevel::OPERATOR;
        $permission = $operator ? "raspberry.command.op" : "raspberry.command.deop";

        if($requester->hasPermission($permission)){
            $event = new PlayerPermissionChangeRequestEvent($requester, $target, $packet->level, $packet->customPermissions);
            $event->call();

            if(!$event->isCancelled() && $requester->isOp() && $requester->hasPermission($permission) &&
                $this->state === self::STATE_IN_GAME && $target->isOnline() && $target->getNetworkSession()->getState() === self::STATE_IN_GAME &&
                ($operator || $packet->level === BedrockPermissionLevel::MEMBER) && $target->isOp() !== $operator){
                $target->setOp($operator);

                if($target === $requester){
                    return;
                }
            }
        }

        if($target->isOnline() && $this->state === self::STATE_IN_GAME){
            $this->sendDataPacket($this->createAbilitiesPacket($target));
        }
    }

    private function handleSimpleEvent(Player $player, SimpleEventPacket $packet) : void{
        $enabled = match($packet->type){
            SimpleEventType::ENABLE_COMMANDS => true,
            SimpleEventType::DISABLE_COMMANDS => false,
            default => null
        };

        if($enabled === null){
            return;
        }

        if($player->isOp()){
            $event = new PlayerCommandToggleRequestEvent($player, $enabled);
            $event->call();

            if($event->isAllowed() && $player->isOp() && $this->state === self::STATE_IN_GAME && $player->areCommandsEnabled() !== $enabled){
                $player->setCommandsEnabled($enabled);
                return;
            }
        }

        if($this->state === self::STATE_IN_GAME){
            $this->sendDataPacket(new SetCommandsEnabledPacket($player->areCommandsEnabled()));
        }
    }

    private function handleText(TextPacket $packet) : void{
        $player = $this->player;

        if($player === null || $this->state !== self::STATE_IN_GAME){
            return;
        }

        if($packet->type !== TextPacket::TYPE_CHAT){
            throw new UnexpectedValueException("Clients may only send chat messages, got text type {$packet->type}");
        }

        if($packet->sourceName !== $player->getName() || $packet->xuid !== $player->getXuid()){
            throw new UnexpectedValueException("Chat message sender does not match the player");
        }

        $message = self::cleanChatMessage($packet->message);

        if($message === null){
            $this->server->getLogger()->debug("Session {$this->id}: dropped an invalid or too long chat message");
            return;
        }

        if($message !== ""){
            $this->server->onPlayerChat($player, $message);
        }
    }

    /**
     * Removes color codes and control characters and trims the message.
     *
     * @return string|null null when the message is not valid UTF-8 or longer than CHAT_MAX_LENGTH characters
     */
    private static function cleanChatMessage(string $message) : ?string{
        $message = preg_replace(['/§./su', '/\p{Cc}/u'], '', $message);

        if($message === null){
            return null;
        }

        $message = trim($message);

        return preg_match_all('/./su', $message) > self::CHAT_MAX_LENGTH ? null : $message;
    }

    private function handleNetworkSettings(RequestNetworkSettingsPacket $request) : void{
        $this->server->getLogger()->debug("Session {$this->id} requested network settings: client protocol={$request->protocolVersion}, server protocol=" . ProtocolInfo::CURRENT_PROTOCOL);

        if($request->protocolVersion !== ProtocolInfo::CURRENT_PROTOCOL){
            $status = new PlayStatusPacket();
            $status->status = $request->protocolVersion < ProtocolInfo::CURRENT_PROTOCOL ? PlayStatusPacket::LOGIN_FAILED_CLIENT_OLD : PlayStatusPacket::LOGIN_FAILED_SERVER_OLD;

            $this->sendDataPacket($status); //the client shows "outdated client/server" itself

            $this->closeReason = "Protocol mismatch: client={$request->protocolVersion}, server=" . ProtocolInfo::CURRENT_PROTOCOL;
            $this->state = self::STATE_DISCONNECTING;
            $this->disconnectAtTick = $this->server->getCurrentTick() + self::DISCONNECT_DELAY_TICKS;
            return;
        }

        $response = new NetworkSettingsPacket();
        $response->compressionThreshold = self::COMPRESSION_THRESHOLD;
        $response->compressionAlgorithm = NetworkSettingsPacket::ALGORITHM_ZLIB;

        $this->sendDataPacket($response);

        $this->compression->enable(self::COMPRESSION_THRESHOLD);
        $this->state = self::STATE_LOGIN;
    }

    private function handleLogin(LoginPacket $packet) : void{
        //the signaling token was already verified with Microsoft's keys, so its name is trustworthy
        $this->displayName = is_string($this->signalingClaims->xname ?? null) ? $this->signalingClaims->xname : null;

        $logger = $this->server->getLogger();
        $language = $this->server->getLanguage();

        $logger->info($language->translate("player.authenticating", ["player" => $this->getDisplayName()]));

        $identity = $this->server->getLoginAuthenticator()->authenticate($packet, $this->signalingClaims);

        $this->displayName = $identity->username;

        $denial = $this->server->getAdmissionDenial($identity, $this->remoteIp);

        if($denial !== null){
            $this->disconnect($denial);
            return;
        }

        $name = mb_strtolower($identity->username, "UTF-8");

        foreach($this->server->getSessions() as $other){
            $otherIdentity = $other->getIdentity();

            if(
                $other !== $this &&
                $otherIdentity !== null &&
                $other->getState() !== self::STATE_CLOSED &&
                ($otherIdentity->xuid === $identity->xuid || $otherIdentity->minecraftId === $identity->minecraftId || mb_strtolower($otherIdentity->username, "UTF-8") === $name)
            ){
                $this->disconnect($language->translate("disconnect.alreadyOnline"), "Already logged in from another session");
                return;
            }
        }

        $full = $language->translate("disconnect.serverFull");
        $event = new PlayerPreLoginEvent($identity, $this->server->getOnlinePlayerCount() >= $this->server->getMaxPlayers() ? $full : null);
        $event->call();
        $kickMessage = $event->getKickMessage();

        if($kickMessage !== null){
            $this->disconnect($kickMessage, $kickMessage === $full ? "Server is full" : "Kept out by a plugin");
            return;
        }

        $this->identity = $identity;

        $status = new PlayStatusPacket();
        $status->status = PlayStatusPacket::LOGIN_SUCCESS;
        $this->sendDataPacket($status);

        $logger->info($language->translate("player.authenticated", ["player" => $identity->username]));

        $this->state = self::STATE_RESOURCE_PACKS;
        $packs = $this->server->getResourcePacks();
        $this->resourcePacksRequired = $packs->arePacksRequired();
        $this->resourcePacks = new ResourcePackNegotiation($packs->getPacks(), $this->resourcePacksRequired);

        $this->sendDataPacket($this->resourcePacks->begin());
    }

    private function handleResourcePackResponse(ResourcePackClientResponsePacket $packet) : void{
        $negotiation = $this->resourcePacks ?? throw new UnexpectedValueException("No resource-pack negotiation exists for this session");

        $this->server->getLogger()->debug("Session {$this->id}: resource-pack response " . $packet->getStatusName());

        $reply = $negotiation->handle($packet);

        if($reply !== null){
            $this->sendDataPacket($reply);
        }

        if($negotiation->isComplete()){
            $this->appliedResourcePacks = $negotiation->getPacks();
            $this->resourcePacks = null;
            $this->startGame();
        }
    }

    private function handlePlayerSkin(Player $player, PlayerSkinPacket $packet) : void{
        if($packet->uuid === null || !$player->getUuid()->equals($packet->uuid) || $packet->skin === null){
            return;
        }

        $skin = $packet->skin;
        $skin->playFabId = $player->getSkin()->playFabId;
        $skin->profileHash = "";
        $skin->trusted = false;
        $skin->primaryUser = false;
        $skin->overrideAppearance = true;

        $event = new PlayerSkinChangeEvent($player, $player->getSkin(), $skin);
        $event->call();

        if($event->isCancelled()){
            $this->sendDataPacket(new PlayerSkinPacket($player->getUuid(), clone $player->getSkin()));
            return;
        }

        $player->setSkin($event->getNewSkin());
    }

    /**
     * Creates the Player and sends everything the client needs before it asks for chunks.
     */
    private function startGame() : void{
        $identity = $this->identity ?? throw new UnexpectedValueException("Cannot start the game before login");
        $denial = $this->server->getAdmissionDenial($identity, $this->remoteIp);

        if($denial !== null){
            $this->disconnect($denial);
            return;
        }

        $worldManager = $this->server->getWorldManager();
        $world = $worldManager->getDefaultWorld();
        $position = $world->getSpawnPosition();
        $yaw = 0.0;
        $pitch = 0.0;
        $data = null;

        try{
            $storage = $this->server->getPlayerDataStorage();
            $data = $storage->load($identity->username, $identity->xuid);

            if($data === null && ($data = $storage->loadBedrockImport($world->getProvider()->getPath(), $identity)) !== null){
                $folderName = $world->getFolderName();
                $data->setString("World", $folderName);

                if($data->getString("SpawnWorld") !== null){
                    $data->setString("SpawnWorld", $folderName);
                }
            }
        }catch(NbtException $error){
            $this->server->getLogger()->warning($this->server->getLanguage()->translate("player.data.broken", ["player" => $identity->username, "reason" => $error->getMessage()]));
        }

        $location = $data === null ? null : Player::getSavedLocation($data, $worldManager);

        if($location !== null){
            [$world, $position, $yaw, $pitch] = $location;
        }

        try{
            $skin = SkinAdapter::fromClientData($identity->clientData);
        }catch(InvalidArgumentException $error){
            $this->server->getLogger()->debug("Session {$this->id}: unusable skin, using the default one: " . $error->getMessage());
            $skin = SkinAdapter::defaultSkin();
        }

        $this->player = new Player($world, $position, $this, $identity, $this->server->getDefaultGameMode(), $skin);
        $this->player->setRotation($yaw, $pitch);

        if($data !== null){
            $this->player->loadData($data);
        }

        $event = new PlayerLoginEvent($this->player, $this->server->getLanguage()->translate("disconnect.loginRefused"));
        $event->call();

        if($event->isCancelled()){
            $this->disconnect($event->getKickMessage(), "Kept out by a plugin");
            return;
        }

        $operators = $this->server->getOperatorList();

        if($identity->xuid !== "" && $operators->isPending($identity->username)){
            $operators->add($identity->xuid, $identity->username);
        }

        $world = $this->player->getWorld();
        $yaw = $this->player->getYaw();
        $pitch = $this->player->getPitch();

        $this->inventoryManager = new InventoryManager($this, $this->player);
        $this->itemStackRequestHandler = new ItemStackRequestHandler($this, $this->player, $this->inventoryManager);

        $eyes = $this->player->getEyePosition();
        $spawn = $world->getSpawnPosition();

        $startGame = new StartGamePacket();
        $startGame->actorUniqueId = $this->player->getId();
        $startGame->actorRuntimeId = $this->player->getId();
        $startGame->playerGameMode = $this->player->getGameMode()->value;
        $startGame->worldGameMode = $this->server->getDefaultGameMode()->value;
        $startGame->commandsEnabled = $this->player->areCommandsEnabled();
        $this->bedrockAchievementsEnabled = !$this->server->isCheatsAllowed() && $this->player->getGameMode() === GameMode::SURVIVAL;
        $startGame->achievementsDisabled = !$this->bedrockAchievementsEnabled;
        $startGame->x = $eyes->x;
        $startGame->y = $eyes->y;
        $startGame->z = $eyes->z;
        $startGame->difficulty = $this->server->getDifficulty()->value;
        $startGame->texturePacksRequired = $this->resourcePacksRequired;
        $startGame->serverAuthoritativeInventory = true;
        $startGame->serverAuthoritativeBlockBreaking = true;
        $this->movementRewindEnabled = $event->isMovementRewindEnabled();
        $startGame->movementRewindHistorySize = $this->movementRewindEnabled ? self::MOVEMENT_REWIND_HISTORY_TICKS : 0;
        $startGame->gameRules = $world->getGameRules()->getAll();
        $startGame->yaw = $yaw;
        $startGame->pitch = $pitch;
        $startGame->spawnX = $spawn->getFloorX();
        $startGame->spawnY = $spawn->getFloorY();
        $startGame->spawnZ = $spawn->getFloorZ();
        $startGame->generator = $world->getGenerator()->getName() === GeneratorFactory::FLAT ? StartGamePacket::GENERATOR_FLAT : StartGamePacket::GENERATOR_INFINITE;
        $startGame->worldName = $world->getName();
        $startGame->levelId = $world->getFolderName();
        $startGame->time = $world->getTime();
        $startGame->dimension = $world->getDimension()->value;
        $startGame->rainLevel = $world->getDimension()->hasWeather() ? $world->getWeather()->getRainLevel() : 0.0;
        $startGame->lightningLevel = $world->getDimension()->hasWeather() ? $world->getWeather()->getThunderLevel() : 0.0;
        $startGame->serverChunkTickRadius = $this->server->getTickDistance();
        $startGame->playerPermissions = $this->player->getBedrockPermissionLevel()->value;
        $startGame->blockDefinitions = [...BlockDefinitions::get(), ...$this->server->getCustomContent()->getBlockDefinitions()];

        $this->dimension = $world->getDimension();

        $this->sendDataPackets([
            new JigsawStructureDataPacket(),
            new VoxelShapesPacket(),
            $startGame,
            $this->server->getActorIdentifierRegistry()->createPacket(),
            $this->server->getBiomeDefinitions(),
            ...$this->server->getEntityPropertySync(),
            ItemRegistryPacket::create($this->server->getItemTypeDictionary()->getRegistryEntries()),
            new SyncWorldClocksPacket(WorldClockOperation::INITIALIZE_REGISTRY, [WorldClock::overworld($world->getWorldClockState())])
        ]);

        $this->state = self::STATE_SPAWNING;
    }

    private function handleGameTestRequest(Player $player, GameTestRequestPacket $request) : void{
        if($this->gameTestRun !== null){
            $player->sendGameTestResult($request->name, "A GameTest is already running");
            return;
        }

        if($request->repetitions < 1 || $request->repetitions > GameTestRun::MAX_REPETITIONS ||
            $request->maxTestsPerBatch < 0 || $request->testsPerRow < 0){
            $player->sendGameTestResult($request->name, "Invalid GameTest repetition or batch settings");
            return;
        }

        $world = $player->getWorld();

        if($request->y < $world->getMinY() || $request->y > $world->getMaxY() || !$world->isChunkLoaded($request->x >> 4, $request->z >> 4)){
            $player->sendGameTestResult($request->name, "GameTest position is outside a loaded chunk");
            return;
        }

        $this->gameTestRun = $this->server->getGameTests()->createRun($player, $request);

        if($this->gameTestRun === null){
            $player->sendGameTestResult($request->name, "Unknown GameTest");
        }
    }

    private function handleCommandBlockUpdate(Player $player, CommandBlockUpdatePacket $packet) : void{
        $x = $packet->x;
        $y = $packet->y;
        $z = $packet->z;
        $world = $player->getWorld();
        $center = new Vector3($x + 0.5, $y + 0.5, $z + 0.5);
        $reachSquared = BlockBreaker::CREATIVE_REACH ** 2;

        if($packet->minecartRuntimeId !== null || !$packet->settings->isValid() || $player->isDead() ||
            !$world->isChunkLoaded($x >> 4, $z >> 4) || $player->getEyePosition()->distanceSquared($center) > $reachSquared ||
            CommandBlockMode::fromBlockName($world->getBlock($x, $y, $z)->getName()) === null){
            return;
        }

        $current = $world->getBlockEntity($x, $y, $z);

        if($current !== null && !$current instanceof CommandBlock){
            return;
        }

        $event = new PlayerCommandBlockUpdateEvent($player, new Position($x, $y, $z, $world), $packet->settings);
        $event->call();

        if($this->state !== self::STATE_IN_GAME || $player->getWorld() !== $world || !$world->isChunkLoaded($x >> 4, $z >> 4)){
            return;
        }

        $block = $current ?? new CommandBlock($x, $y, $z);

        if(!$event->isCancelled() && $player->isOp() && !$player->isDead() && $player->getGameMode() === GameMode::CREATIVE &&
            $player->getEyePosition()->distanceSquared($center) <= $reachSquared && $world->getBlockEntity($x, $y, $z) === $current &&
            $block->setSettings($world, $event->getSettings())){
            return;
        }

        $state = $world->getBlock($x, $y, $z);
        $this->sendBlock($x, $y, $z, $state);
        $current = $world->getBlockEntity($x, $y, $z);

        if($current instanceof CommandBlock){
            $this->sendDataPacket(BlockActorDataPacket::create($x, $y, $z, $current->getSpawnData()));
        }
    }

    private function handleStructureBlockUpdate(Player $player, StructureBlockUpdatePacket $packet) : void{
        $x = $packet->x;
        $y = $packet->y;
        $z = $packet->z;
        $world = $player->getWorld();
        $reach = BlockBreaker::CREATIVE_REACH;

        if($player->isDead() || !$world->isChunkLoaded($x >> 4, $z >> 4) ||
            $player->getEyePosition()->distanceSquared(new Vector3($x + 0.5, $y + 0.5, $z + 0.5)) > $reach * $reach ||
            $world->getBlock($x, $y, $z)->getName() !== BlockIds::STRUCTURE_BLOCK){
            return;
        }

        $block = $world->getBlockEntity($x, $y, $z) ?? new StructureBlock($x, $y, $z);

        if(!$block instanceof StructureBlock){
            return;
        }

        $event = new PlayerStructureBlockUpdateEvent($player, new Position($x, $y, $z, $world), $packet);
        $event->call();

        if($this->state !== self::STATE_IN_GAME || $player->getWorld() !== $world){
            return;
        }

        if($event->isCancelled() || !$player->isOp() || $player->isDead() || $player->getGameMode() !== GameMode::CREATIVE ||
            !$block->setEditorData($world, $packet->data, $packet->keepStructureVoid, $player->getId())){
            if($world->isChunkLoaded($x >> 4, $z >> 4)){
                $state = $world->getBlock($x, $y, $z);
                $this->sendBlock($x, $y, $z, $state);
                $current = $world->getBlockEntity($x, $y, $z);

                if($state->getName() === BlockIds::STRUCTURE_BLOCK && $current instanceof StructureBlock){
                    $this->sendDataPacket(BlockActorDataPacket::create($x, $y, $z, $current->getSpawnData()));
                }
            }
        }
    }

    private function handleStructureTemplateRequest(StructureTemplateDataRequestPacket $packet) : void{
        $type = match($packet->operation){
            StructureTemplateRequestOperation::QUERY => StructureTemplateResponseType::QUERY,
            StructureTemplateRequestOperation::EXPORT_FROM_SAVE, StructureTemplateRequestOperation::EXPORT_FROM_LOAD => StructureTemplateResponseType::EXPORT,
            StructureTemplateRequestOperation::NONE => StructureTemplateResponseType::NONE
        };

        if($type === StructureTemplateResponseType::NONE){
            return;
        }

        $template = $packet->operation === StructureTemplateRequestOperation::EXPORT_FROM_SAVE ?
            null : $this->server->getStructureTemplates()->get($packet->name);
        $player = $this->player;

        if($player !== null){
            $event = new PlayerStructureTemplateRequestEvent($player, $packet, $template);
            $event->call();
            $player->sendStructureTemplate($packet->name, $type, $event->getTemplate());
        }
    }

    private function handleRequestChunkRadius(RequestChunkRadiusPacket $packet) : void{
        $this->chunkRadius = max(1, min($packet->radius, $this->server->getViewDistance()));

        $this->sendDataPacket(ChunkRadiusUpdatedPacket::create($this->chunkRadius));

        if($this->state === self::STATE_SPAWNING){
            $status = new PlayStatusPacket();
            $status->status = PlayStatusPacket::PLAYER_SPAWN;

            $this->sendDataPacket(new SetCommandsEnabledPacket($this->player?->areCommandsEnabled() ?? true));
            $this->sendAbilities();
            $this->sendAdventureSettings();
            $this->player?->sendCameraAimAssistPresets();
            $this->player?->sendCameraSplines();
            $this->player?->sendCameraPresets();
            $this->lastMovementSpeed = null;
            $this->sendAttributes();
            $this->sendHealth();
            $this->sendOwnMetadata();
            $this->sendSpawnPositions();
            $this->sendDataPacket($this->server->getTrimData());
            $this->inventoryManager?->sendAll();
            $this->sendDataPackets([$status, $this->server->getCreativeContent(), $this->server->getCraftingData()]);
            $this->player?->getRecipeBook()->sendAll();

            $this->state = self::STATE_LOADING;
        }

        $this->updateChunkQueue(true);
    }

    private function handleLocalPlayerInitialized(SetLocalPlayerAsInitializedPacket $packet) : void{
        if($this->state !== self::STATE_LOADING || $this->player === null){
            return; //the client sometimes repeats this packet; only the first one matters
        }

        if($packet->actorRuntimeId !== $this->player->getId()){
            throw new UnexpectedValueException("Initialized packet names entity {$packet->actorRuntimeId}, expected {$this->player->getId()}");
        }

        $this->state = self::STATE_IN_GAME;
        $this->joined = true;
        $this->player->clearCamera();
        $this->inventoryManager?->syncHeldItem();
        $this->player->onSpawned();

        $this->server->getLogger()->info($this->server->getLanguage()->translate("player.joined", ["player" => $this->getDisplayName()]));
        $this->server->onPlayerJoin($this->player);
    }

    private function handlePlayerAuthInput(PlayerAuthInputPacket $packet) : void{
        $player = $this->player;

        if($player === null || $player->isClosed() || $player->isDead()){
            return;
        }

        $this->lastInputTick = $packet->tick;

        if($packet->hasFlag(PlayerAuthInputPacket::FLAG_SWAP_OFFHAND)){
            $this->swapOffhand();
        }

        $position = new Vector3($packet->x, round($packet->y - $player->getEyeHeight(), 4), $packet->z);

        if($this->pendingTeleport !== null){
            if($position->distance($this->pendingTeleport) > 1.0){
                return;
            }

            $this->pendingTeleport = null;
        }

        if($packet->hasFlag(PlayerAuthInputPacket::FLAG_START_FLYING)){
            $player->onClientFlightToggle(true);

            if(!$this->isConnected()){
                return;
            }

        }elseif($packet->hasFlag(PlayerAuthInputPacket::FLAG_STOP_FLYING)){
            $player->onClientFlightToggle(false);
        }

        if($packet->hasFlag(PlayerAuthInputPacket::FLAG_START_SPRINTING)){
            $player->setSprinting(true);
        }elseif($packet->hasFlag(PlayerAuthInputPacket::FLAG_STOP_SPRINTING)){
            $player->setSprinting(false);
        }

        if($packet->hasFlag(PlayerAuthInputPacket::FLAG_START_SNEAKING)){
            $player->setSneaking(true);
        }elseif($packet->hasFlag(PlayerAuthInputPacket::FLAG_STOP_SNEAKING)){
            $player->setSneaking(false);
        }

        if($packet->hasFlag(PlayerAuthInputPacket::FLAG_START_SWIMMING)){
            $player->setSwimming(true);
        }elseif($packet->hasFlag(PlayerAuthInputPacket::FLAG_STOP_SWIMMING)){
            $player->setSwimming(false);
        }

        $vehicle = $player->getVehicle();

        if($vehicle !== null){
            $this->handleRiding($player, $vehicle, $packet);
            return;
        }

        if($player->isSleeping()){
            return;
        }

        $from = $player->getPosition();
        $onGround = $packet->hasFlag(PlayerAuthInputPacket::FLAG_VERTICAL_COLLISION) && $position->y <= $from->y;

        $movement = $player->getMovementCheck();
        $wasGliding = $player->isGliding();
        $startGliding = !$wasGliding && !$onGround && $packet->hasFlag(PlayerAuthInputPacket::FLAG_START_GLIDING) &&
            $player->canGlide() && !$movement->hasGlideSupport($position);
        $gliding = ($wasGliding || $startGliding) &&
            (!$packet->hasFlag(PlayerAuthInputPacket::FLAG_STOP_GLIDING) || ($onGround && $wasGliding));
        $verdict = $movement->check($from, $position, $packet->tick, $onGround, $wasGliding || $gliding, $this->server->isCheatsAllowed());

        if($verdict === MovementCheck::FLYING){
            $player->kickForFlying();
            return;
        }

        if($verdict === MovementCheck::CORRECT){
            $this->server->getLogger()->debug("Moved {$player->getName()} back from {$position} to {$from}");
            $player->teleport($from);
            $player->getMovementCheck()->reset(0);
            return;
        }

        if(PlayerMoveEvent::hasHandlers() && ($position->x !== $from->x || $position->y !== $from->y || $position->z !== $from->z || $packet->yaw !== $player->getYaw() || $packet->pitch !== $player->getPitch())){
            $event = new PlayerMoveEvent($player, $from, $position, $packet->yaw, $packet->pitch);
            $event->call();

            if($event->isCancelled()){
                if($player->getPosition()->equals($from) && $this->sendMovementCorrection(Vector3::zero())){
                    $player->getMovementCheck()->reset(0);
                }else{
                    $player->teleport($from);
                }
                return;
            }

            if($event->isChanged()){
                $player->teleport($event->getTo());
                return;
            }
        }

        $player->move($position, $packet->yaw, $packet->pitch);
        $player->setGliding($gliding);
        $player->onClientMove($from, $onGround, $packet->hasFlag(PlayerAuthInputPacket::FLAG_START_JUMPING),
            $wasGliding && $packet->hasFlag(PlayerAuthInputPacket::FLAG_HORIZONTAL_COLLISION));

        if($player->isDead()){
            return;
        }

        if($this->state === self::STATE_IN_GAME && $player->isMovementDebugEnabled()){
            $postMove = $player->getPosition();
            $this->sendDataPacket(new ServerPlayerPostMovePositionPacket($postMove->x, $postMove->y, $postMove->z));
        }

        $this->handleBlockActions($player, $packet);

        $this->updateChunkQueue(false);
    }

    private function handleRiding(Player $player, Rideable $vehicle, PlayerAuthInputPacket $packet) : void{
        if($packet->hasFlag(PlayerAuthInputPacket::FLAG_START_SNEAKING)){
            $vehicle->removePassenger($player);
            return;
        }

        $player->setRotation($packet->yaw, $packet->pitch);

        if($vehicle instanceof Boat && $vehicle->getDriver() === $player && $packet->hasFlag(PlayerAuthInputPacket::FLAG_IN_CLIENT_PREDICTED_VEHICLE) && $packet->predictedVehicleId === $vehicle->getId()){
            $vehicle->moveByDriver($player, new Vector3($packet->x, $packet->y - $vehicle->getNetworkOffset(), $packet->z), $packet->vehicleYaw ?? $vehicle->getYaw(),
                $packet->hasFlag(PlayerAuthInputPacket::FLAG_PADDLING_LEFT), $packet->hasFlag(PlayerAuthInputPacket::FLAG_PADDLING_RIGHT));
        }elseif($vehicle instanceof Minecart){
            $vehicle->steer($player, $packet->headYaw, $packet->moveX, $packet->moveZ);
        }

        $this->handleBlockActions($player, $packet);
        $this->updateChunkQueue(false);
    }

    /**
     * Breaking blocks, and the inventory request the client sends when mining with a tool.
     */
    private function handleBlockActions(Player $player, PlayerAuthInputPacket $packet) : void{
        $player->getBlockBreaker()->onInputTick();

        foreach($packet->blockActions as $action){
            $this->handleBlockAction($player, $action->action, $action->x, $action->y, $action->z, $action->face);
        }

        $interaction = $packet->itemInteraction;

        if($interaction !== null){
            if($interaction->action === UseItemData::ACTION_BREAK_BLOCK){
                $this->finishBlockBreak($player, $interaction);
            }elseif($interaction->action === UseItemData::ACTION_CLICK_BLOCK){
                $player->getBlockPlacer()->useItemOn($interaction);
            }elseif($interaction->action === UseItemData::ACTION_CLICK_AIR){
                if($this->selectHotbarSlot($player, $interaction->hotbarSlot)){
                    $player->getItemUser()->useInAir($interaction->triggerType === UseItemData::TRIGGER_SIMULATION_TICK);
                }
            }

            if($this->inventoryManager !== null){
                $this->syncLegacySlots($player, $this->inventoryManager, $packet->legacySlots);
            }
        }

        if($packet->itemStackRequest !== null){
            $this->itemStackRequestHandler?->handleRequests([$packet->itemStackRequest]);
        }
    }

    private function handleBlockAction(Player $player, int $action, int $x, int $y, int $z, int $face) : void{
        $breaker = $player->getBlockBreaker();

        match($action){
            PlayerBlockAction::START_BREAK => $breaker->start($x, $y, $z, $face),
            PlayerBlockAction::CONTINUE_DESTROY_BLOCK => $breaker->start($x, $y, $z, $face, continuing: true),
            PlayerBlockAction::ABORT_BREAK => $breaker->stop($x, $y, $z, true),
            PlayerBlockAction::STOP_BREAK => $breaker->stop($x, $y, $z, false),
            PlayerBlockAction::CRACK_BREAK => $breaker->isBreaking($x, $y, $z) ? $breaker->setFace($face) : null,
            PlayerBlockAction::PREDICT_DESTROY_BLOCK => $breaker->finish($x, $y, $z, $face),
            default => null
        };
    }

    private function finishBlockBreak(Player $player, UseItemData $data) : void{
        if(!$player->isDead() && $this->selectHotbarSlot($player, $data->hotbarSlot)){
            $player->getBlockBreaker()->finish($data->x, $data->y, $data->z, $data->face);
        }
    }

    /**
     * @internal
     */
    public function canOpenVirtualContainer() : bool{
        $player = $this->player;

        return $this->state === self::STATE_IN_GAME && !$this->inventoryOpen && $player !== null &&
            $player->isSpawned() && $player->isAlive() && !$player->isSleeping() && !$player->isShowingCredits() &&
            $player->getGameMode() !== GameMode::SPECTATOR && !$this->isChangingDimension();
    }

    public function getInventoryManager() : ?InventoryManager{
        return $this->inventoryManager;
    }

    /**
     * Crafting uses the 3x3 grid while a crafting table is open.
     */
    public function setLargeCraftingGrid(bool $large) : void{
        $this->itemStackRequestHandler?->setLargeGrid($large);
    }

    /**
     * Sends the held slot again, to undo an item the client thought it used.
     */
    public function resendHeldItem() : void{
        if($this->player !== null){
            $this->inventoryManager?->sendSlot($this->player->getInventory(), $this->player->getInventory()->getHeldSlot());
        }
    }

    /**
     * Sends one block, to show a change or to undo what the client predicted.
     */
    public function sendBlock(int $x, int $y, int $z, BlockState $block) : void{
        $this->sendBlockLayer($x, $y, $z, $block, 0);
    }

    public function sendBlockLayer(int $x, int $y, int $z, BlockState $block, int $layer) : void{
        $packet = UpdateBlockPacket::create($x, $y, $z, $this->server->getBlockTranslator()->getNetworkId($block));
        $packet->layer = $layer;
        $this->sendDataPacket($packet);
    }

    /**
     * Recomputes which chunks the client needs when it moved to another chunk (or always when $force).
     */
    private function updateChunkQueue(bool $force) : void{
        $player = $this->player;

        if($player === null || $this->chunkRadius === 0){
            return;
        }

        $position = $player->getPosition();
        $centerX = $position->getChunkX();
        $centerZ = $position->getChunkZ();

        if(!$force && $centerX === $this->lastChunkX && $centerZ === $this->lastChunkZ){
            return;
        }

        $this->lastChunkX = $centerX;
        $this->lastChunkZ = $centerZ;

        $radius = $this->chunkRadius;
        $wanted = [];
        $queue = [];

        for($x = -$radius; $x <= $radius; ++$x){
            for($z = -$radius; $z <= $radius; ++$z){
                if($x * $x + $z * $z > $radius * $radius){
                    continue;
                }

                $key = ($centerX + $x) . ":" . ($centerZ + $z);
                $wanted[$key] = true;

                if(!isset($this->sentChunks[$key]) && !isset($this->encodingChunks[$key])){
                    $queue[] = [$centerX + $x, $centerZ + $z, $x * $x + $z * $z];
                }
            }
        }

        //the client drops chunks outside the publisher radius by itself
        foreach($this->sentChunks as $key => $_){
            if(!isset($wanted[$key])){
                unset($this->sentChunks[$key], $this->subChunkColumns[$key]);
            }
        }

        $this->wantedChunks = $wanted;

        usort($queue, static fn(array $a, array $b) : int => $a[2] <=> $b[2]);

        $this->chunkQueue = [];

        foreach($queue as [$x, $z]){
            $this->chunkQueue[] = [$x, $z];
        }

        $this->sendDataPacket(NetworkChunkPublisherUpdatePacket::create($position->getFloorX(), $position->getFloorY(), $position->getFloorZ(), $radius << 4));
    }

    private function sendQueuedChunks() : void{
        if($this->chunkQueue === [] || $this->player === null){
            return;
        }

        $world = $this->player->getWorld();

        while($this->chunkQueue !== [] && count($this->encodingChunks) < self::CHUNKS_IN_FLIGHT){
            [$x, $z] = array_shift($this->chunkQueue);
            $key = $x . ":" . $z;

            if(!isset($this->sentChunks[$key]) && !isset($this->encodingChunks[$key])){
                $this->encodeChunk($world, $x, $z);
            }
        }
    }

    /**
     * Has a worker encode the chunk and sends it once that is done. The client only counts as
     * having it from then on, block changes before that go into a new encoding.
     */
    private function encodeChunk(World $world, int $x, int $z) : void{
        $key = $x . ":" . $z;
        $epoch = $this->chunkEpoch;
        $this->encodingChunks[$key] = true;

        $world->requestChunk($x, $z, function(Chunk $chunk) use ($world, $x, $z, $key, $epoch) : void{
            if($epoch !== $this->chunkEpoch || !$this->isConnected()){
                return;
            }

            if(!isset($this->wantedChunks[$key]) || $this->player?->getWorld() !== $world){
                unset($this->encodingChunks[$key]);
                return;
            }

            $column = $this->isSubChunkRequestsEnabled();
            $this->encodeLoadedChunk($world, $chunk, $x, $z, $key, $epoch, !$column && $this->isClientChunkCacheEnabled(), $column);
        });
    }

    private function encodeLoadedChunk(World $world, Chunk $chunk, int $x, int $z, string $key, int $epoch, bool $cached, bool $column = false) : void{
        $revision = $chunk->getRevision();

        $threshold = $this->compression->isEnabled() ? $this->compression->getThreshold() : -1;
        $onDone = function(string $batch) use ($world, $chunk, $x, $z, $key, $epoch, $revision, $cached, $column) : void{
            if($epoch !== $this->chunkEpoch || !$this->isConnected()){
                return;
            }

            unset($this->encodingChunks[$key]);

            if(!isset($this->wantedChunks[$key]) || $this->player?->getWorld() !== $world){
                return;
            }

            if($chunk->getRevision() !== $revision){
                $this->encodeChunk($world, $x, $z);
                return;
            }

            if($column && !$this->isSubChunkRequestsEnabled()){
                $this->encodingChunks[$key] = true;
                $this->encodeLoadedChunk($world, $chunk, $x, $z, $key, $epoch, $this->isClientChunkCacheEnabled());
                return;
            }

            if($cached){
                $batch = $this->isClientChunkCacheEnabled() ? $this->chunkBlobs->reserve($batch) : null;

                if($batch === null){
                    $this->encodingChunks[$key] = true;
                    $this->encodeLoadedChunk($world, $chunk, $x, $z, $key, $epoch, false);
                    return;
                }
            }

            $this->flush();

            if(!$this->isConnected()){
                return;
            }

            $this->server->getTransport()->sendReliable($this->id, $batch);

            if(!$this->isConnected()){
                return;
            }

            $this->sentChunks[$key] = true;

            if($column){
                $this->subChunkColumns[$key] = true;
            }else{
                $this->syncChunkBlockEntities($chunk);
            }
        };

        if($column){
            $chunk->encodeColumn($threshold, $world->getDimension(), $onDone);
        }else{
            $chunk->encode($threshold, $world->getDimension(), $onDone, $cached);
        }
    }

    private function queueSubChunks(SubChunkRequestPacket $request) : void{
        $center = new SubChunkRequestPacket($request->dimension, $request->x, $request->y, $request->z);

        foreach($request->offsets as $offset){
            if($this->subChunkQueue->count() + $this->subChunksInFlight >= SubChunkRequestPacket::MAX_OFFSETS){
                break;
            }

            $this->subChunkQueue->enqueue([$center, $offset]);
        }
    }

    private function sendQueuedSubChunks() : void{
        $world = $this->player?->getWorld();

        if($world === null){
            return;
        }

        for($i = 0; $i < self::CHUNKS_IN_FLIGHT && $this->subChunksInFlight < self::CHUNKS_IN_FLIGHT && !$this->subChunkQueue->isEmpty(); ++$i){
            [$request, $offset] = $this->subChunkQueue->dequeue();
            $this->sendRequestedSubChunk($world, $request, $offset);
        }
    }

    /**
     * @param array{int, int, int} $offset
     */
    private function sendRequestedSubChunk(World $world, SubChunkRequestPacket $request, array $offset) : void{
        [$dx, $dy, $dz] = $offset;
        $dimension = $world->getDimension();
        $x = $request->x + $dx;
        $y = $request->y + $dy;
        $z = $request->z + $dz;
        $key = $x . ":" . $z;

        $failure = match(true){
            $request->dimension !== $dimension->value => SubChunkResult::WRONG_DIMENSION,
            $y < $dimension->getMinSubChunk() || $y > ($dimension->getMaxY() >> 4) => SubChunkResult::INDEX_OUT_OF_BOUNDS,
            !isset($this->subChunkColumns[$key]) || ($chunk = $world->getChunk($x, $z)) === null => SubChunkResult::CHUNK_NOT_FOUND,
            default => null
        };

        if($failure !== null){
            $this->sendDataPacket(new SubChunkPacket($request->dimension, $request->x, $request->y, $request->z, new SubChunkEntry($dx, $dy, $dz, $failure)));
            return;
        }

        $epoch = $this->chunkEpoch;
        $revision = $chunk->getRevision();
        ++$this->subChunksInFlight;

        $chunk->encodeSubChunk($y, function(string $payload) use ($world, $request, $offset, $chunk, $key, $x, $y, $z, $epoch, $revision) : void{
            --$this->subChunksInFlight;

            if($epoch !== $this->chunkEpoch || !$this->isConnected() || !isset($this->subChunkColumns[$key])){
                return;
            }

            if($world->getChunk($x, $z) !== $chunk || $chunk->getRevision() !== $revision){
                $this->subChunkQueue->unshift([$request, $offset]);
                return;
            }

            [$dx, $dy, $dz] = $offset;
            $entry = $payload === "" ?
                new SubChunkEntry($dx, $dy, $dz, SubChunkResult::SUCCESS_ALL_AIR) :
                new SubChunkEntry($dx, $dy, $dz, SubChunkResult::SUCCESS, $payload . $chunk->encodeBlockEntities($y));
            $this->sendDataPacket(new SubChunkPacket($request->dimension, $request->x, $request->y, $request->z, $entry));
            $this->syncChunkBlockEntities($chunk, $y);
        });
    }

    private function syncChunkBlockEntities(Chunk $chunk, ?int $sectionY = null) : void{
        foreach($chunk->getBlockEntities() as $blockEntity){
            if($sectionY !== null && ($blockEntity->getY() >> 4) !== $sectionY){
                continue;
            }

            if($blockEntity instanceof ItemFrame){
                $this->server->getMapManager()->watchFrame($this->player, $blockEntity);
            }elseif($blockEntity instanceof Jukebox){
                $blockEntity->sendPlayback($this->player);
            }
        }
    }

    private function forgetChunks() : void{
        $this->sentChunks = [];
        $this->subChunkColumns = [];
        $this->subChunkQueue = new SplQueue();
        $this->chunkQueue = [];
        $this->wantedChunks = [];
        $this->encodingChunks = [];
        ++$this->chunkEpoch;
    }
}