<?php

declare(strict_types=1);

namespace raspberry\block\entity;

use raspberry\inventory\Inventory;

use raspberry\item\Item;
use raspberry\item\ItemSerializer;

use raspberry\math\Vector3;

use raspberry\nbt\NbtException;
use raspberry\nbt\tag\CompoundTag;

use raspberry\network\mcpe\NetworkSession;
use raspberry\network\mcpe\protocol\ClientboundUpdateSoundDataPacket;
use raspberry\network\mcpe\protocol\PlaySoundPacket;
use raspberry\network\mcpe\protocol\RecordStartedPacket;

use raspberry\player\Player;

use raspberry\world\GameRules;
use raspberry\world\World;

use WeakReference;

use function strlen;
use function substr;

class Jukebox extends BlockEntity implements TickableBlockEntity{

    /** disc ID => comparator signal, ticks until playback finishes */
    private const array DISCS = [
        "minecraft:music_disc_13" => [1, 3580],
        "minecraft:music_disc_cat" => [2, 3720],
        "minecraft:music_disc_blocks" => [3, 6920],
        "minecraft:music_disc_chirp" => [4, 3720],
        "minecraft:music_disc_far" => [5, 3500],
        "minecraft:music_disc_mall" => [6, 3960],
        "minecraft:music_disc_mellohi" => [7, 1940],
        "minecraft:music_disc_stal" => [8, 3020],
        "minecraft:music_disc_strad" => [9, 3780],
        "minecraft:music_disc_ward" => [10, 5040],
        "minecraft:music_disc_11" => [11, 1440],
        "minecraft:music_disc_wait" => [12, 4780],
        "minecraft:music_disc_pigstep" => [13, 3000],
        "minecraft:music_disc_otherside" => [14, 3920],
        "minecraft:music_disc_5" => [15, 3580],
        "minecraft:music_disc_relic" => [14, 4380],
        "minecraft:music_disc_precipice" => [13, 6000],
        "minecraft:music_disc_creator" => [12, 3540],
        "minecraft:music_disc_creator_music_box" => [11, 1480],
        "minecraft:music_disc_tears" => [10, 3520],
        "minecraft:music_disc_lava_chicken" => [9, 2700],
        "minecraft:music_disc_bounce" => [8, 4700],
        "minecraft:music_disc_flurry" => [7, 3100]
    ];

    private ?Item $record = null;

    private int $ticksPlaying = 0;

    private ?int $soundHandle = null;

    /** @var array<int, WeakReference<NetworkSession>> */
    private array $listeners = [];

    /** nearby redstone may still have power saved from a playing disc */
    private bool $updateOnLoad = false;

    public function getSaveId() : string{
        return "Jukebox";
    }

    public static function isDisc(Item $item) : bool{
        return !$item->isNull() && isset(self::DISCS[$item->getId()]);
    }

    public function getRecord() : ?Item{
        return $this->record;
    }

    public function getSignal() : int{
        return $this->record === null ? 0 : self::DISCS[$this->record->getId()][0];
    }

    public function isPlaying() : bool{
        return $this->ticksPlaying > 0;
    }

    /**
     * Puts a disc in an empty jukebox and starts playing it.
     */
    public function insert(World $world, Item $disc) : void{
        if($this->record !== null || !self::isDisc($disc)){
            return;
        }

        $this->record = (clone $disc)->setCount(1);
        $this->ticksPlaying = 1;
        $this->soundHandle = PlaySoundPacket::allocateHandle();
        $this->updatePlayback($world);

        foreach($world->getPlayersViewing($this->getX() >> 4, $this->getZ() >> 4) as $player){
            $this->sendPlayback($player);
        }
    }

    /**
     * @internal
     */
    public function sendPlayback(Player $player) : void{
        if($this->soundHandle === null || $this->record === null || isset($this->listeners[$player->getId()])){
            return;
        }

        [$x, $y, $z] = [$this->getX(), $this->getY(), $this->getZ()];
        $sound = "record." . substr($this->record->getId(), strlen("minecraft:music_disc_"));
        $packet = PlaySoundPacket::create($sound, new Vector3($x + 0.5, $y + 0.5, $z + 0.5));
        $packet->loopCount = 0;
        $packet->bypassListenerRange = true;
        $packet->soundHandle = $this->soundHandle;
        $packet->playbackPosition = ($this->ticksPlaying - 1) / 20.0;

        $session = $player->getNetworkSession();
        $this->listeners[$player->getId()] = WeakReference::create($session);
        $session->sendDataPackets([$packet, RecordStartedPacket::create($x, $y, $z, $this->soundHandle)]);
    }

    /**
     * @internal
     */
    public function stopSound() : void{
        if($this->soundHandle === null){
            return;
        }

        $packet = ClientboundUpdateSoundDataPacket::create($this->soundHandle, ClientboundUpdateSoundDataPacket::STOP);
        $listeners = $this->listeners;
        $this->listeners = [];
        $this->soundHandle = null;

        foreach($listeners as $listener){
            $listener->get()?->sendDataPacket($packet);
        }
    }

    public function tick(World $world, int $currentTick) : void{
        if($this->updateOnLoad){
            $this->updateOnLoad = false;
            $world->getRedstoneUpdater()->update($this->getX(), $this->getY(), $this->getZ());
        }

        if($this->ticksPlaying === 0 || $this->record === null){
            return;
        }

        if(++$this->ticksPlaying > self::DISCS[$this->record->getId()][1]){
            $this->ticksPlaying = 0;
            $this->stopSound();
            $this->updatePlayback($world);
        }
    }

    public function transferTo(World $world, Inventory $inventory) : bool{
        $record = $this->record;

        if($record === null || !$inventory->canAddItem($record)){
            return false;
        }

        $this->takeRecord($world);
        $inventory->addItem($record);

        return true;
    }

    /**
     * Stops the music and pops the disc out on top.
     */
    public function eject(World $world) : void{
        $record = $this->takeRecord($world);

        if($record !== null){
            $world->dropItem(new Vector3($this->getX() + 0.5, $this->getY() + 1.01, $this->getZ() + 0.5), $record);
        }
    }

    public function readData(CompoundTag $nbt) : void{
        $this->stopSound();
        $this->record = null;
        $this->ticksPlaying = 0;
        $this->updateOnLoad = false;

        try{
            $tag = $nbt->getCompoundTag("RecordItem");
            $record = $tag === null ? null : ItemSerializer::deserialize($tag);

            if($record !== null && self::isDisc($record)){
                $this->record = $record->setCount(1);
                $this->updateOnLoad = true;
            }
        }catch(NbtException){
        }
    }

    public function writeData(CompoundTag $nbt) : void{
        $nbt->setInt("BlockEntityVersion", 0);

        if($this->record !== null){
            $nbt->setTag("RecordItem", ItemSerializer::serialize($this->record));
        }
    }

    public function getSpawnData() : CompoundTag{
        return parent::getSpawnData()
            ->setByte("FinishedRecording", $this->isPlaying() ? 0 : 1)
            ->setLong("TicksPlaying", $this->ticksPlaying);
    }

    public function onBreak(World $world) : array{
        $record = $this->takeRecord($world);

        return $record === null || !$world->getGameRules()->getBool(GameRules::DO_TILE_DROPS) ? [] : [$record];
    }

    private function takeRecord(World $world) : ?Item{
        $record = $this->record;

        if($record === null){
            return null;
        }

        $this->record = null;
        $this->ticksPlaying = 0;
        $this->stopSound();
        $this->updatePlayback($world);

        return $record;
    }

    private function updatePlayback(World $world) : void{
        $this->updateOnLoad = false;
        $this->setChanged();
        $world->sendBlockEntity($this);
        $world->getRedstoneUpdater()->update($this->getX(), $this->getY(), $this->getZ());
    }
}