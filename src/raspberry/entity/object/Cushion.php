<?php

declare(strict_types=1);

namespace raspberry\entity\object;

use raspberry\block\BlockCollision;
use raspberry\block\BlockIds;
use raspberry\block\BlockProperties;
use raspberry\block\BlockState;

use raspberry\entity\EntityIds;
use raspberry\entity\Vehicle;

use raspberry\event\player\PlayerInteractEntityEvent;

use raspberry\item\Item;
use raspberry\item\ItemIds;

use raspberry\math\Facing;
use raspberry\math\Vector3;

use raspberry\nbt\tag\CompoundTag;

use raspberry\network\mcpe\protocol\types\EntityMetadata;

use raspberry\player\Player;

use raspberry\world\GameRules;
use raspberry\world\World;

use function abs;
use function array_search;
use function is_finite;
use function str_ends_with;

class Cushion extends Vehicle{

    private const array ITEMS = [
        ItemIds::BLACK_CUSHION, ItemIds::RED_CUSHION, ItemIds::GREEN_CUSHION, ItemIds::BROWN_CUSHION,
        ItemIds::BLUE_CUSHION, ItemIds::PURPLE_CUSHION, ItemIds::CYAN_CUSHION, ItemIds::LIGHT_GRAY_CUSHION,
        ItemIds::GRAY_CUSHION, ItemIds::PINK_CUSHION, ItemIds::LIME_CUSHION, ItemIds::YELLOW_CUSHION,
        ItemIds::LIGHT_BLUE_CUSHION, ItemIds::MAGENTA_CUSHION, ItemIds::ORANGE_CUSHION, ItemIds::WHITE_CUSHION
    ];

    private const int SUPPORT_TICKS = 100;

    private int $supportTicks = 0;

    private int $variant;

    private int $supportY;

    public function __construct(World $world, Vector3 $position, int $variant, int $supportY, float $yaw){
        $this->variant = $variant;
        $this->supportY = $supportY;

        $this->yaw = $yaw;
        parent::__construct($world, $position);
    }

    public static function variantOf(string $item) : ?int{
        $variant = array_search($item, self::ITEMS, true);
        return $variant === false ? null : $variant;
    }

    public static function place(World $world, int $x, int $y, int $z, int $face, int $variant, float $clickY, float $yaw) : ?self{
        if($face !== Facing::UP || !isset(self::ITEMS[$variant]) || $y < $world->getMinY() || $y > $world->getMaxY() ||
            !$world->isChunkLoaded($x >> 4, $z >> 4)){
            return null;
        }

        $height = self::getSurface($world->getBlock($x, $y, $z), $clickY);

        if($height === null){
            return null;
        }

        $position = new Vector3($x + 0.5, $y + $height, $z + 0.5);

        foreach($world->getEntities() as $entity){
            if($entity instanceof self && !$entity->isClosed() &&
                $entity->distanceToBox($position->add(0.0, 0.1245, 0.0)) < 0.1245){
                return null;
            }
        }

        $yaw = Facing::toLegacyDirection(Facing::fromYaw($yaw)) * 90.0;
        return new self($world, $position, $variant, $y, $yaw);
    }

    private static function getSurface(BlockState $block, float $clickY) : ?float{
        $name = $block->getName();
        return match(true){
            $block->hasProperty(BlockProperties::MINECRAFT_VERTICAL_HALF) && str_ends_with($name, "_slab") =>
                $block->getProperty(BlockProperties::MINECRAFT_VERTICAL_HALF) === "bottom" ? 0.5 : 1.0,
            str_ends_with($name, "_stairs") && $block->hasProperty(BlockProperties::UPSIDE_DOWN_BIT) &&
                $block->getProperty(BlockProperties::UPSIDE_DOWN_BIT) === false =>
                $clickY < 0.75 ? 0.5 : 1.0,
            str_ends_with($name, "_carpet"), str_ends_with($name, "_rail"), $name === BlockIds::RAIL => 1 / 16,
            $name === BlockIds::SNOW_LAYER => ((int) $block->getProperty(BlockProperties::HEIGHT) + 1) / 8,
            $name === BlockIds::WATERLILY => 3 / 32,
            $name === BlockIds::FARMLAND, $name === BlockIds::GRASS_PATH => 14.9 / 16,
            $name === BlockIds::BED => 9 / 16,
            $name === BlockIds::ENCHANTING_TABLE => 12 / 16,
            str_ends_with($name, "trapdoor") && $block->hasProperty(BlockProperties::UPSIDE_DOWN_BIT) && $block->hasProperty(BlockProperties::OPEN_BIT) => $block->getProperty(BlockProperties::OPEN_BIT) === true ||
                $block->getProperty(BlockProperties::UPSIDE_DOWN_BIT) === true ? 1.0 : 3 / 16,
            BlockCollision::isSolid($block) => 1.0,
            default => null
        };
    }

    public static function fromSave(World $world, CompoundTag $tag) : ?self{
        [$x, $y, $z] = [$tag->getDouble("X"), $tag->getDouble("Y"), $tag->getDouble("Z")];
        $anchor = $tag->getInt("SupportY");
        $variant = $tag->getInt("Variant", 15) ?? 15;
        $yaw = $tag->getFloat("Yaw", 0.0) ?? 0.0;

        if($x === null || $y === null || $z === null || $anchor === null || !isset(self::ITEMS[$variant]) ||
            !is_finite($x) || !is_finite($y) || !is_finite($z) || !is_finite($yaw) || $anchor < $world->getMinY() || $anchor > $world->getMaxY()){
            return null;
        }

        return new self($world, new Vector3($x, $y, $z), $variant, $anchor, $yaw);
    }

    public function save() : ?CompoundTag{
        if($this->closed){
            return null;
        }

        $tag = new CompoundTag();
        $tag->setString("identifier", EntityIds::CUSHION);
        $tag->setDouble("X", $this->position->x);
        $tag->setDouble("Y", $this->position->y);
        $tag->setDouble("Z", $this->position->z);
        $tag->setInt("SupportY", $this->supportY);
        $tag->setInt("Variant", $this->variant);
        $tag->setFloat("Yaw", $this->yaw);
        return $tag;
    }

    public function getNetworkTypeId() : string{
        return EntityIds::CUSHION;
    }

    public function getWidth() : float{
        return 0.999;
    }

    public function getHeight() : float{
        return 0.249;
    }

    public function getMotion() : Vector3{
        return Vector3::zero();
    }

    public function createMetadata() : EntityMetadata{
        $metadata = new EntityMetadata();
        $metadata->setInt(EntityMetadata::KEY_VARIANT, $this->variant);
        $metadata->setFloat(EntityMetadata::KEY_WIDTH, $this->getWidth());
        $metadata->setFloat(EntityMetadata::KEY_HEIGHT, $this->getHeight());
        $metadata->setFloat(EntityMetadata::KEY_SCALE, 1.0);
        return $metadata;
    }

    public function getSeat(Player $rider) : Vector3{
        return new Vector3(0.0, 0.0625, 0.0);
    }

    public function getRiderRotationOffset() : float{
        return -90.0;
    }

    protected function getPlayerRidingYOffset(Player $rider) : float{
        return -0.4;
    }

    protected function findDismountSpot(?Vector3 $at) : Vector3{
        return $this->position->add(0.0, $this->getHeight() + 0.025, 0.0);
    }

    public function getInteractText(Player $player) : string{
        return $this->canBoard($player) ? "action.interact.ride.cushion" : "";
    }

    public function interact(Player $player) : void{
        if(!$this->canBoard($player) || $player->isSneaking()){
            return;
        }

        $event = new PlayerInteractEntityEvent($player, $this, $player->getInventory()->getItemInHand());
        $event->call();

        if(!$event->isCancelled()){
            $this->addPassenger($player);
        }
    }

    public function hurt(float $amount, ?Player $attacker = null) : void{
        if($attacker === null || $attacker->getGameMode()->allowsBuilding()){
            $this->destroy(true);
        }
    }

    public function destroy(bool $drop) : void{
        if($this->closed){
            return;
        }

        if($drop && $this->world->getGameRules()->getBool(GameRules::DO_ENTITY_DROPS)){
            $this->world->dropItem($this->position, new Item(self::ITEMS[$this->variant]));
        }

        $this->close();
    }

    public function tick(int $currentTick) : void{
        $this->dropLostPassengers();

        if(++$this->supportTicks >= self::SUPPORT_TICKS){
            $this->supportTicks = 0;
            $block = $this->world->getBlock($this->position->getFloorX(), $this->supportY, $this->position->getFloorZ());
            $height = self::getSurface($block, $this->position->y - $this->supportY);

            if($height === null || abs($this->supportY + $height - $this->position->y) > 0.001){
                $this->destroy(true);
                return;
            }
        }

        if($currentTick % 20 === 0){
            $this->updateViewers();
        }
    }
}