<?php

declare(strict_types=1);

namespace raspberry\player;

use raspberry\entity\effect\Effect;

use raspberry\item\ItemIds;

use raspberry\math\Vector3;

use raspberry\network\mcpe\NetworkSession;
use raspberry\network\mcpe\protocol\LocatorBarPacket;
use raspberry\network\mcpe\protocol\PlayerLocationPacket;
use raspberry\network\mcpe\protocol\types\locator\LocatorWaypoint;
use raspberry\network\mcpe\protocol\types\locator\LocatorWaypointAction;

use raspberry\utils\UUID;

use raspberry\world\Dimension;

use InvalidArgumentException;
use Random\RandomException;

use function count;
use function is_finite;

class LocatorBar{

    public const int UPDATE_TICKS = 10;

    private const string DOT_TEXTURE = "textures/ui/locator_bar_dot_";

    private const array CONCEALING_HEADS = [
        ItemIds::CARVED_PUMPKIN => true,
        ItemIds::CREEPER_HEAD => true,
        ItemIds::DRAGON_HEAD => true,
        ItemIds::PIGLIN_HEAD => true,
        ItemIds::PLAYER_HEAD => true,
        ItemIds::SKELETON_SKULL => true,
        ItemIds::WITHER_SKELETON_SKULL => true,
        ItemIds::ZOMBIE_HEAD => true
    ];

    private const array COLORS = [0xffededed, 0xff54ffff, 0xffff5454, 0xffffd354, 0xff54ff54, 0xffff54ff, 0xff5454ff, 0xffffa054];

    /**
     * @var array<int, array{id: UUID, position: ?Vector3, dot: int, clientPosition: bool}>
     */
    private array $tracked = [];

    /**
     * @var array<string, Dimension>
     */
    private array $custom = [];

    private Player $viewer;

    public function __construct(Player $viewer){
        $this->viewer = $viewer;
    }

    /**
     * Adds a waypoint for this viewer and returns its handle.
     *
     * @throws RandomException
     */
    public function addWaypoint(Vector3 $position, int $color = 0xffffffff, string $texture = self::DOT_TEXTURE . "0",
        float $size = 1.0, ?Dimension $dimension = null) : UUID{
        self::validatePosition($position);

        if($color < 0 || $color > 0xffffffff || !is_finite($size) || $size <= 0.0 || $texture === ""){
            throw new InvalidArgumentException("Invalid locator waypoint appearance");
        }

        $id = UUID::random();
        $dimension ??= $this->viewer->getWorld()->getDimension();
        $waypoint = new LocatorWaypoint($id, LocatorWaypointAction::ADD, true, clone $position, $dimension->value,
            $texture, [$size, $size], $color, false);
        $this->viewer->getNetworkSession()->sendDataPacket(new LocatorBarPacket([$waypoint]));
        $this->custom[$id->toString()] = $dimension;
        return $id;
    }

    public function moveWaypoint(UUID $id, Vector3 $position, ?Dimension $dimension = null) : bool{
        $key = $id->toString();

        if(!isset($this->custom[$key])){
            return false;
        }

        self::validatePosition($position);
        $dimension ??= $this->custom[$key];
        $this->custom[$key] = $dimension;
        $waypoint = new LocatorWaypoint($id, LocatorWaypointAction::UPDATE, position: clone $position, dimension: $dimension->value);
        $this->viewer->getNetworkSession()->sendDataPacket(new LocatorBarPacket([$waypoint]));
        return true;
    }

    public function removeWaypoint(UUID $id) : bool{
        $key = $id->toString();

        if(!isset($this->custom[$key])){
            return false;
        }

        unset($this->custom[$key]);
        $this->viewer->getNetworkSession()->sendDataPacket(new LocatorBarPacket([new LocatorWaypoint($id, LocatorWaypointAction::REMOVE)]));
        return true;
    }

    /**
     * @internal
     */
    public function tick() : void{
        $viewer = $this->viewer;
        $session = $viewer->getNetworkSession();

        if($session->getState() !== NetworkSession::STATE_IN_GAME || $session->isChangingDimension()){
            return;
        }

        $world = $viewer->getWorld();
        $dimension = $world->getDimension()->value;
        $viewerPosition = $viewer->getEyePosition();
        $players = $world->getPlayers();
        $locations = [];
        $waypoints = [];
        $hidden = [];

        foreach($players as $id => $player){
            if($player === $viewer || !$player->isSpawned() || !$player->isOnline()){
                unset($players[$id]);
                continue;
            }

            $old = $this->tracked[$id] ?? null;

            if(!$player->isVisibleTo($viewer) || $player->getGameMode() === GameMode::SPECTATOR ||
                $player->isSneaking() || $player->getEffects()->has(Effect::INVISIBILITY) ||
                isset(self::CONCEALING_HEADS[$player->getArmorInventory()->getHelmet()->getId()])){
                if($old !== null && $old["position"] !== null){
                    $waypoints[] = new LocatorWaypoint($old["id"], LocatorWaypointAction::UPDATE, visible: false);
                    $hidden[] = new PlayerLocationPacket($id);
                    $this->tracked[$id]["position"] = null;
                }
                continue;
            }

            $position = $player->getEyePosition();
            $distance = $position->distanceSquared($viewerPosition);
            $dot = match(true){
                $distance < 100 ** 2 => 0,
                $distance < 200 ** 2 => 1,
                $distance < 500 ** 2 => 2,
                default => 3
            };
            $size = [1.0, 1.0, 0.6, 0.2][$dot];
            $clientPosition = isset($player->getViewers()[$viewer->getId()]) &&
                $session->hasChunk($position->getChunkX(), $position->getChunkZ());
            $handle = $old["id"] ?? UUID::random();
            $becomesVisible = $old === null || $old["position"] === null;
            $authorityChanged = $old === null || $old["clientPosition"] !== $clientPosition;
            $positionChanged = $becomesVisible || (!$clientPosition &&
                ($authorityChanged || !$old["position"]->equals($position)));
            $dotChanged = $old === null || $old["dot"] !== $dot;

            if($positionChanged){
                $locations[] = new PlayerLocationPacket($id, $position);
            }

            if($positionChanged || $dotChanged || $authorityChanged){
                $waypoints[] = new LocatorWaypoint(
                    $handle,
                    $old === null ? LocatorWaypointAction::ADD : LocatorWaypointAction::UPDATE,
                    $becomesVisible ? true : null,
                    $positionChanged ? $position : null,
                    $dimension,
                    $dotChanged ? self::DOT_TEXTURE . $dot : null,
                    $dotChanged ? [$size, $size] : null,
                    $old === null ? self::COLORS[$id % count(self::COLORS)] : null,
                    $authorityChanged ? $clientPosition : null,
                    $old === null ? $id : null
                );
            }

            $this->tracked[$id] = ["id" => $handle, "position" => $position, "dot" => $dot, "clientPosition" => $clientPosition];
        }

        foreach($this->tracked as $id => $old){
            if(!isset($players[$id])){
                $waypoints[] = new LocatorWaypoint($old["id"], LocatorWaypointAction::REMOVE);

                if($old["position"] !== null){
                    $hidden[] = new PlayerLocationPacket($id);
                }

                unset($this->tracked[$id]);
            }
        }

        if($waypoints !== []){
            $session->sendDataPackets([...$locations, new LocatorBarPacket($waypoints), ...$hidden]);
        }
    }

    private static function validatePosition(Vector3 $position) : void{
        if(!is_finite($position->x) || !is_finite($position->y) || !is_finite($position->z)){
            throw new InvalidArgumentException("Locator waypoint coordinates must be finite");
        }
    }
}