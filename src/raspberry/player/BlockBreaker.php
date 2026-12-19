<?php

declare(strict_types=1);

namespace raspberry\player;

use raspberry\block\BlockBreakInfo;
use raspberry\block\BlockCollision;
use raspberry\block\BlockLoot;
use raspberry\block\BlockIds;
use raspberry\block\BlockProperties;
use raspberry\block\BlockSupport;
use raspberry\block\BlockState;
use raspberry\block\DragonEgg;
use raspberry\block\InfestedBlocks;
use raspberry\block\RedstoneOre;
use raspberry\block\NoteBlocks;
use raspberry\block\StairsShape;
use raspberry\block\Tripwire;
use raspberry\block\entity\ItemFrame;
use raspberry\block\entity\Lectern;

use raspberry\entity\object\ExperienceOrb;

use raspberry\event\block\BlockBreakEvent;
use raspberry\event\player\PlayerInteractEvent;

use raspberry\item\ItemIds;
use raspberry\item\ToolInfo;
use raspberry\item\enchantment\Enchantment;

use raspberry\math\Facing;
use raspberry\math\Vector3;

use raspberry\network\mcpe\protocol\Packet;
use raspberry\network\mcpe\protocol\AnimatePacket;
use raspberry\network\mcpe\protocol\LevelEventPacket;
use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\types\LevelEvent;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use raspberry\world\Chunk;
use raspberry\world\Dimension;
use raspberry\world\GameRules;
use raspberry\world\World;
use raspberry\world\liquid\LiquidEngine;

use JsonException;

use function intdiv;
use function min;

class BlockBreaker{

    /** how far from the eyes blocks can be broken */
    public const float REACH = 8.0;
    public const float CREATIVE_REACH = 14.0;

    /** finishing this share of the break time is accepted (the client's ticks can bunch up) */
    public const float TIME_TOLERANCE = 0.8;

    /** exhaustion per block broken */
    public const float EXHAUSTION = 0.005;

    private const int HIT_SOUND_TICKS = 4;

    /** how often other players see the arm swing while breaking */
    private const int SWING_TICKS = 5;

    private Player $player;

    /** @var array{int, int, int}|null */
    private ?array $target = null;

    private ?int $stoppedAt = null;

    private int $startTick = 0;

    /** redone every tick, so switching tools counts */
    private int $breakTicks = 0;

    /** 0 to 1 */
    private float $progress = 0.0;

    /** the face the particles come off */
    private int $face = Facing::UP;

    /** counts the client's input packets, one per client tick */
    private int $inputTicks = 0;

    /** @var array{int, int, int, int}|null */
    private ?array $tookBlockItem = null;

    /** @var array{int, int, int, int}|null */
    private ?array $extinguishedOn = null;

    private const array TURTLE_EGGS = [
        "four_egg" => "three_egg",
        "three_egg" => "two_egg",
        "two_egg" => "one_egg"
    ];

    public function __construct(Player $player){
        $this->player = $player;
    }

    public function isBreaking(int $x, int $y, int $z) : bool{
        return $this->target === [$x, $y, $z];
    }

    /**
     * @throws JsonException
     */
    public function onInputTick() : void{
        ++$this->inputTicks;

        if($this->stoppedAt !== null){
            if($this->inputTicks - $this->stoppedAt > 1){
                $this->abort();
            }

            return;
        }

        if($this->target === null){
            return;
        }

        [$x, $y, $z] = $this->target;
        $world = $this->player->getWorld();
        $block = $world->getBlock($x, $y, $z);

        if($block->getName() === BlockIds::AIR){
            $this->abort();
            return;
        }

        if(!$this->player->getGameMode()->hasInstantBuild()){
            $ticks = $this->getBreakTicks($block);

            if($ticks !== $this->breakTicks){
                $this->breakTicks = $ticks;

                if($ticks > 0){
                    $this->broadcastToAll(LevelEventPacket::create(LevelEvent::UPDATE_BLOCK_CRACKING, $x, $y, $z, intdiv(65535, $ticks)), $x, $z);
                }
            }

            $this->progress = $ticks > 0 ? min(1.0, $this->progress + 1 / $ticks) : 1.0;

            $world->broadcastPacket($x, $z, LevelEventPacket::create(LevelEvent::PARTICLES_CRACK_BLOCK_DOWN + $this->face, $x, $y, $z, $this->getNetworkId($block)));
        }

        if(($this->inputTicks - $this->startTick) % self::HIT_SOUND_TICKS === 0){
            $this->broadcast(LevelSoundEventPacket::create(LevelSoundEvent::HIT, $x + 0.5, $y + 0.5, $z + 0.5, $this->getNetworkId($block)), $x, $z);
        }

        if(($this->inputTicks - $this->startTick) % self::SWING_TICKS === 0){
            $this->player->swingArm(AnimatePacket::SWING_MINE);
        }
    }

    public function setFace(int $face) : void{
        if($face >= Facing::DOWN && $face <= Facing::EAST){
            $this->face = $face;
        }
    }

    /**
     * @throws JsonException
     */
    public function start(int $x, int $y, int $z, int $face = Facing::UP, bool $continuing = false) : void{
        if($continuing && $this->recentlyExtinguished($x, $y, $z)){
            return;
        }

        if(!$continuing){
            $this->extinguishedOn = null;
        }

        if($this->stoppedAt === null && $this->isBreaking($x, $y, $z)){
            $this->setFace($face);
            return;
        }

        $this->abort();

        $world = $this->player->getWorld();
        $fire = $this->getFireOnFace($world, $x, $y, $z, $face);
        $block = $this->getBreakableBlock($x, $y, $z, $fire !== null);

        if($block === null){
            if($fire !== null){
                $this->player->getNetworkSession()->sendBlock(...$fire);
            }

            return;
        }

        $event = new PlayerInteractEvent($this->player, $block, new Vector3($x, $y, $z), $face, $this->player->getInventory()->getItemInHand(), PlayerInteractEvent::LEFT_CLICK_BLOCK);
        $event->call();

        if($fire !== null){
            $this->extinguishedOn = [$x, $y, $z, $this->inputTicks];
            [$fireX, $fireY, $fireZ, $state] = $fire;

            if($event->isCancelled()){
                if(!$world->isClosed() && $this->player->getWorld() === $world && $world->isChunkLoaded($fireX >> 4, $fireZ >> 4)){
                    $this->player->getNetworkSession()->sendBlock($fireX, $fireY, $fireZ, $world->getBlock($fireX, $fireY, $fireZ));
                }
            }else{
                $this->extinguishFire($world, $fireX, $fireY, $fireZ, $state, $face);
            }

            return;
        }

        if($event->isCancelled()){
            $this->player->getNetworkSession()->sendBlock($x, $y, $z, $block);
            return;
        }

        if($block->getName() === BlockIds::DRAGON_EGG && !$this->player->getGameMode()->hasInstantBuild() &&
            $this->player->getWorld() === $world && DragonEgg::teleport($world, $x, $y, $z)){
            $this->player->swingArm(AnimatePacket::SWING_MINE);
            return;
        }

        if($this->takeBlockItem($x, $y, $z)){
            return;
        }

        RedstoneOre::light($this->player->getWorld(), $x, $y, $z);

        if($block->getName() === BlockIds::NOTEBLOCK){
            NoteBlocks::play($this->player->getWorld(), $x, $y, $z);
        }

        $this->target = [$x, $y, $z];
        $this->startTick = $this->inputTicks;
        $this->progress = 0.0;
        $this->setFace($face);
        $this->player->swingArm(AnimatePacket::SWING_MINE);

        if($this->player->getGameMode()->hasInstantBuild()){
            $this->breakTicks = 0;
            $this->progress = 1.0;
            return;
        }

        $this->breakTicks = $this->getBreakTicks($block);

        if($this->breakTicks > 0){
            $this->progress = 1 / $this->breakTicks;
            $this->broadcastToAll(LevelEventPacket::create(LevelEvent::START_BLOCK_CRACKING, $x, $y, $z, intdiv(65535, $this->breakTicks)), $x, $z);
        }else{
            $this->progress = 1.0;
        }
    }

    private function getBreakTicks(BlockState $block) : int{
        return BlockBreakInfo::get($block->getName())->getBreakTicks($this->player->getInventory()->getItemInHand(), $block->getName(), $this->getSpeedMultiplier());
    }

    private function getSpeedMultiplier() : float{
        $multiplier = $this->player->getEffects()->getBreakSpeedMultiplier();

        if($this->player->isHeadInWater() && $this->player->getArmorInventory()->getHelmet()->getEnchantmentLevel(Enchantment::AQUA_AFFINITY) <= 0){
            $multiplier /= 5;
        }

        return $multiplier;
    }

    public function abort() : void{
        $this->stoppedAt = null;

        if($this->target === null){
            return;
        }

        [$x, $y, $z] = $this->target;
        $this->target = null;

        if($this->breakTicks > 0){
            $this->broadcastToAll(LevelEventPacket::create(LevelEvent::STOP_BLOCK_CRACKING, $x, $y, $z), $x, $z);
        }
    }

    public function stop(int $x, int $y, int $z, bool $aborted) : void{
        if(!$this->isBreaking($x, $y, $z)){
            return;
        }

        if($aborted){
            $this->abort();
        }else{
            // A completion can arrive just after the stop.
            $this->stoppedAt ??= $this->inputTicks;
        }
    }

    /**
     * The client says the block broke. It is broken when the player was breaking that block
     * long enough, else the client gets the block back.
     *
     * @throws JsonException
     */
    public function finish(int $x, int $y, int $z, int $face = Facing::UP) : void{
        $world = $this->player->getWorld();

        if($this->recentlyExtinguished($x, $y, $z)){
            if($world->isChunkLoaded($x >> 4, $z >> 4)){
                $this->player->getNetworkSession()->sendBlock($x, $y, $z, $world->getBlock($x, $y, $z));
            }

            return;
        }

        if($this->getFireOnFace($world, $x, $y, $z, $face) !== null){
            $this->start($x, $y, $z, $face);
            return;
        }

        $block = $this->getBreakableBlock($x, $y, $z);

        if($block === null){
            if($this->isBreaking($x, $y, $z)){
                $this->abort();
            }

            return;
        }

        if($this->tookBlockItem !== null && [$this->tookBlockItem[0], $this->tookBlockItem[1], $this->tookBlockItem[2]] === [$x, $y, $z] && $this->inputTicks - $this->tookBlockItem[3] <= 10){
            $this->player->getNetworkSession()->sendBlock($x, $y, $z, $block);
            return;
        }

        $creative = $this->player->getGameMode()->hasInstantBuild();
        $breaking = $this->isBreaking($x, $y, $z);

        if(!$breaking && ($creative || $this->getBreakTicks($block) === 0)){
            $this->start($x, $y, $z, $face);
            $breaking = $this->isBreaking($x, $y, $z);
        }

        $reason = match(true){
            !$breaking => "it was not being broken",
            !$creative && $this->progress < self::TIME_TOLERANCE => "it was only " . (int) ($this->progress * 100) . "% broken",
            default => null
        };

        if($breaking){
            $this->abort();
        }

        if($reason !== null){
            $this->player->getNetworkSession()->getServer()->getLogger()->debug("{$this->player->getName()} could not break the block at $x $y $z: $reason");
            $this->player->getNetworkSession()->sendBlock($x, $y, $z, $block);
            return;
        }

        $this->breakBlock($x, $y, $z);
    }

    private function recentlyExtinguished(int $x, int $y, int $z) : bool{
        return $this->extinguishedOn !== null && [$x, $y, $z] === [$this->extinguishedOn[0], $this->extinguishedOn[1], $this->extinguishedOn[2]] &&
            $this->inputTicks - $this->extinguishedOn[3] <= 10;
    }

    /**
     * @return array{int, int, int, BlockState}|null
     */
    private function getFireOnFace(World $world, int $x, int $y, int $z, int $face) : ?array{
        if($face < Facing::DOWN || $face > Facing::EAST){
            return null;
        }

        [$dx, $dy, $dz] = Facing::offset($face);
        [$x, $y, $z] = [$x + $dx, $y + $dy, $z + $dz];

        if($y < $world->getMinY() || $y > $world->getMaxY() || !$world->isChunkLoaded($x >> 4, $z >> 4)){
            return null;
        }

        $fire = $world->getBlock($x, $y, $z);
        return $fire->getName() === BlockIds::FIRE ? [$x, $y, $z, $fire] : null;
    }

    private function extinguishFire(World $world, int $x, int $y, int $z, BlockState $fire, int $face) : void{
        $player = $this->player;

        if($world->isClosed() || $player->getWorld() !== $world || !$world->isChunkLoaded($x >> 4, $z >> 4)){
            return;
        }

        $current = $world->getBlock($x, $y, $z);

        if(!$current->equals($fire)){
            $player->getNetworkSession()->sendBlock($x, $y, $z, $current);
            return;
        }

        $event = new BlockBreakEvent($player, $fire, new Vector3($x, $y, $z), [], $player->getInventory()->getItemInHand(), Facing::opposite($face));
        $event->call();

        if($world->isClosed() || $player->getWorld() !== $world || !$world->isChunkLoaded($x >> 4, $z >> 4)){
            return;
        }

        $current = $world->getBlock($x, $y, $z);

        if($event->isCancelled() || !$current->equals($fire)){
            $player->getNetworkSession()->sendBlock($x, $y, $z, $current);
            return;
        }

        $world->setBlock($x, $y, $z, $this->air());
        $world->broadcastPacket($x, $z, LevelSoundEventPacket::create(LevelSoundEvent::EXTINGUISH_FIRE, $x + 0.5, $y + 0.5, $z + 0.5));
        $player->swingArm(AnimatePacket::SWING_MINE);
    }

    /**
     * The block if this player may break it now, else null (and the client gets it back).
     *
     * @throws JsonException
     */
    private function getBreakableBlock(int $x, int $y, int $z, bool $extinguishing = false) : ?BlockState{
        $player = $this->player;
        $world = $player->getWorld();

        if($y < Chunk::MIN_Y || $y > Chunk::MAX_Y || !$world->isChunkLoaded($x >> 4, $z >> 4)){
            return null;
        }

        $block = $world->getBlock($x, $y, $z);
        $gameMode = $player->getGameMode();
        $reach = $gameMode->hasInstantBuild() ? self::CREATIVE_REACH : self::REACH;

        $allowed = $block->getName() !== BlockIds::AIR &&
            !$player->isDead() &&
            $gameMode->allowsBuilding() &&
            $player->getEyePosition()->distance(new Vector3($x + 0.5, $y + 0.5, $z + 0.5)) <= $reach &&
            ($extinguishing || ($gameMode->hasInstantBuild() ? ToolInfo::getType($player->getInventory()->getItemInHand()->getId()) !== "sword" : BlockBreakInfo::get($block->getName())->isBreakable()));

        if(!$allowed){
            if($block->getName() !== BlockIds::AIR){
                $player->getNetworkSession()->sendBlock($x, $y, $z, $block);
            }

            return null;
        }

        return $block;
    }

    private function takeBlockItem(int $x, int $y, int $z) : bool{
        $world = $this->player->getWorld();
        $entity = $world->getBlockEntity($x, $y, $z);

        if($entity instanceof ItemFrame && $entity->getItem() !== null){
            $item = $entity->popItem();
            $entity->sendUpdate($world);
            $this->tookBlockItem = [$x, $y, $z, $this->inputTicks];

            if($item !== null){
                $world->dropItem(new Vector3($x + 0.5, $y + 0.5, $z + 0.5), $item);
                $world->broadcastPacket($x, $z, LevelEventPacket::create(LevelEvent::SOUND_ITEM_FRAME_REMOVE_ITEM, $x + 0.5, $y + 0.5, $z + 0.5));
            }

            return true;
        }

        $book = $entity instanceof Lectern ? $entity->getBook() : null;

        if($book === null){
            return false;
        }

        $entity->setBook(null);
        $world->sendBlockEntity($entity);
        $world->getRedstoneUpdater()->update($x, $y, $z);
        $this->tookBlockItem = [$x, $y, $z, $this->inputTicks];

        foreach($this->player->getInventory()->addItem($book) as $left){
            $world->dropItem(new Vector3($x + 0.5, $y + 1, $z + 0.5), $left);
        }

        return true;
    }

    /**
     * @throws JsonException
     */
    private function breakBlock(int $x, int $y, int $z) : void{
        $player = $this->player;
        $world = $player->getWorld();
        $block = $world->getBlock($x, $y, $z);
        $info = BlockBreakInfo::get($block->getName());
        $held = $player->getInventory()->getItemInHand();
        $entity = $world->getBlockEntity($x, $y, $z);
        $tileDrops = $world->getGameRules()->getBool(GameRules::DO_TILE_DROPS);

        $creative = $player->getGameMode()->hasInstantBuild();
        $silkTouch = $held->getEnchantmentLevel(Enchantment::SILK_TOUCH) > 0;
        $drops = $tileDrops && !$creative ? BlockLoot::getDrops($block, $held) : [];
        $event = new BlockBreakEvent($player, $block, new Vector3($x, $y, $z), $drops, $held, $this->face, $tileDrops && !$creative);
        $event->call();

        if($world->isClosed() || $player->getWorld() !== $world || !$world->isChunkLoaded($x >> 4, $z >> 4)){
            return;
        }

        $current = $world->getBlock($x, $y, $z);

        if($event->isCancelled() || !$current->equals($block) || $world->getBlockEntity($x, $y, $z) !== $entity){
            $player->getNetworkSession()->sendBlock($x, $y, $z, $current);
            return;
        }

        if(Tripwire::isWire($block->getName()) && $held->getId() === ItemIds::SHEARS){
            Tripwire::disarm($world, $x, $y, $z);
        }

        $name = $block->getName();
        $replacement = $this->air();

        if($creative && $name === BlockIds::TURTLE_EGG){
            $eggs = self::TURTLE_EGGS[$block->getProperty(BlockProperties::TURTLE_EGG_COUNT)] ?? null;

            if($eggs !== null){
                $replacement = $block->withProperty(BlockProperties::TURTLE_EGG_COUNT, $eggs);
            }
        }elseif(!$creative && !$silkTouch && ($name === BlockIds::ICE || $name === BlockIds::FROSTED_ICE) &&
            $world->getDimension() !== Dimension::NETHER && $y > $world->getMinY()){
            $below = $world->getBlock($x, $y - 1, $z);

            if(BlockCollision::isSolid($below) || LiquidEngine::isWater($below) ||
                $below->getName() === BlockIds::LAVA || $below->getName() === BlockIds::FLOWING_LAVA){
                $replacement = $player->getNetworkSession()->getServer()->getBlockStateRegistry()->getDefaultState(BlockIds::WATER);
            }
        }

        $world->setBlock($x, $y, $z, $replacement);
        $particles = LevelEventPacket::create(LevelEvent::PARTICLES_DESTROY_BLOCK, $x + 0.5, $y + 0.5, $z + 0.5, $this->getNetworkId($block));
        $this->broadcastToAll($particles, $x, $z);

        $player->getNetworkSession()->sendDataPacket(LevelSoundEventPacket::create(LevelSoundEvent::BREAK, $x + 0.5, $y + 0.5, $z + 0.5, $this->getNetworkId($block)));

        $other = $this->getOtherHalf($block, $x, $y, $z);

        if($other !== null){
            [$ox, $oy, $oz] = $other;

            if($oy >= Chunk::MIN_Y && $oy <= Chunk::MAX_Y && $world->isChunkLoaded($ox >> 4, $oz >> 4) && $world->getBlock($ox, $oy, $oz)->getName() === $block->getName()){
                $world->setBlock($ox, $oy, $oz, $this->air());
            }
        }

        if($block->hasProperty(BlockProperties::MINECRAFT_CORNER)){
            StairsShape::updateAround($world, $x, $y, $z);
        }

        $center = new Vector3($x + 0.5, $y + 0.5, $z + 0.5);

        foreach($entity?->onBreak($world) ?? [] as $content){
            $world->dropItem(clone $center, $content);
        }

        if(!$creative){
            $drops = $event->getDrops();

            if($tileDrops && InfestedBlocks::isInfested($block) && !$silkTouch){
                InfestedBlocks::release($world, $x, $y, $z);
            }

            foreach($entity?->getDrops($drops) ?? $drops as $drop){
                $world->dropItem(clone $center, $drop);
            }
        }

        ExperienceOrb::award($world, $center, $event->getXp());

        if($creative){
            return;
        }

        $player->exhaust(self::EXHAUSTION);

        $wear = ToolInfo::getBlockWear($held->getId(), $info->breaksInstantly());

        if($wear > 0 && $held->equals($player->getInventory()->getItemInHand())){
            $player->wearHeld($wear);
        }
    }

    /**
     * @return array{int, int, int}|null
     */
    private function getOtherHalf(BlockState $block, int $x, int $y, int $z) : ?array{
        if($block->hasProperty(BlockProperties::UPPER_BLOCK_BIT)){
            $upper = $block->getProperty(BlockProperties::UPPER_BLOCK_BIT) === true;

            if($upper && BlockSupport::canStayWithoutUpperHalf($block->getName())){
                return null;
            }

            return [$x, $upper ? $y - 1 : $y + 1, $z];
        }

        if($block->getName() === BlockIds::SEAGRASS){
            return match($block->getProperty(BlockProperties::SEA_GRASS_TYPE)){
                "double_top" => [$x, $y - 1, $z],
                "double_bot" => [$x, $y + 1, $z],
                default => null
            };
        }

        if($block->hasProperty(BlockProperties::HEAD_PIECE_BIT)){
            $facing = $block->hasProperty(BlockProperties::DIRECTION) ?
                Facing::fromLegacyDirection((int) $block->getProperty(BlockProperties::DIRECTION)) :
                Facing::fromName((string) $block->getProperty(BlockProperties::MINECRAFT_CARDINAL_DIRECTION));
            [$dx, , $dz] = Facing::offset($facing);

            return $block->getProperty(BlockProperties::HEAD_PIECE_BIT) === true ? [$x - $dx, $y, $z - $dz] : [$x + $dx, $y, $z + $dz];
        }

        return null;
    }

    private function air() : BlockState{
        return $this->player->getNetworkSession()->getServer()->getBlockStateRegistry()->getDefaultState(BlockIds::AIR);
    }

    private function getNetworkId(BlockState $block) : int{
        return $this->player->getNetworkSession()->getServer()->getBlockTranslator()->getNetworkId($block);
    }

    /**
     * Sends a packet to the players who can see the block, the one breaking it too.
     */
    private function broadcastToAll(Packet $packet, int $x, int $z) : void{
        $this->player->getWorld()->broadcastPacket($x, $z, $packet);
    }

    /**
     * Sends a packet to the other players who can see the block.
     */
    private function broadcast(Packet $packet, int $x, int $z) : void{
        $this->player->getWorld()->broadcastPacket($x, $z, $packet, $this->player);
    }
}