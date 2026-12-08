<?php

declare(strict_types=1);

namespace raspberry\block;

use raspberry\item\Item;
use raspberry\item\ItemIds;

use raspberry\nbt\tag\CompoundTag;
use raspberry\nbt\tag\IntTag;
use raspberry\nbt\tag\ListTag;

use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\PositionTrackingDBServerBroadcastPacket;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use raspberry\player\GameMode;
use raspberry\player\Player;

use raspberry\utils\Config;

use raspberry\world\World;

use OverflowException;
use Throwable;

use function count;
use function is_array;
use function is_int;
use function sprintf;

class Lodestones{

    private const string NEXT_ID = "nextId";
    private const string HANDLE = "trackingHandle";

    private Config $data;

    /** @var array<string, int> */
    private array $handles = [];

    /** @var array<int, array{string, int, int, int, int}> */
    private array $removed = [];

    public function __construct(string $path){
        $this->data = new Config($path, Config::JSON, [self::NEXT_ID => 1]);

        foreach($this->data->getAll() as $id => $entry){
            if(is_int($id) && is_array($entry) && count($entry) === 5){
                [$world, $dimension, $x, $y, $z] = $entry;
                $this->handles["$world:$dimension:$x:$y:$z"] = $id;
            }
        }
    }

    public function bind(Player $player, int $x, int $y, int $z, Item $held) : void{
        $world = $player->getWorld();
        $name = $world->getOverworld()->getName();
        $dimension = $world->getDimension()->value;
        $key = "$name:$dimension:$x:$y:$z";
        $id = $this->handles[$key] ?? null;

        if($id === null){
            $id = $this->data->getInt(self::NEXT_ID);

            if($id < 1 || $id > 0x7fffffff){
                throw new OverflowException("No lodestone tracking IDs left");
            }

            $entry = [$name, $dimension, $x, $y, $z];
            $this->data->set($id, $entry);
            $this->data->set(self::NEXT_ID, $id + 1);

            try{
                $this->data->save();
            }catch(Throwable $error){
                $this->data->remove($id);
                $this->data->set(self::NEXT_ID, $id);
                throw $error;
            }

            $this->handles[$key] = $id;
            $world->broadcastToLevel(self::positionPacket($id, $entry));
        }

        $linked = $held->getId() === ItemIds::LODESTONE_COMPASS;
        $creative = $player->getGameMode() === GameMode::CREATIVE;
        $compass = $linked ? clone $held : (new Item(ItemIds::LODESTONE_COMPASS))->setCustomName($held->getCustomName());
        $compass->getExtraTags()->setInt(self::HANDLE, $id);
        $inventory = $player->getInventory();

        if($linked || ($held->getCount() === 1 && !$creative)){
            $inventory->setItemInHand($compass);
        }else{
            if(!$creative){
                $inventory->setItemInHand((clone $held)->setCount($held->getCount() - 1));
            }

            foreach($inventory->addItem($compass) as $left){
                $world->dropItem($player->getPosition(), $left);
            }
        }

        $world->broadcastPacket($x, $z, LevelSoundEventPacket::create(LevelSoundEvent::LODESTONE_COMPASS_LINK_COMPASS_TO_LODESTONE, $x + 0.5, $y + 0.5, $z + 0.5));
    }

    public function remove(World $world, int $x, int $y, int $z) : ?PositionTrackingDBServerBroadcastPacket{
        $name = $world->getOverworld()->getName();
        $dimension = $world->getDimension()->value;
        $key = "$name:$dimension:$x:$y:$z";
        $id = $this->handles[$key] ?? null;

        if($id === null){
            return null;
        }

        $entry = [$name, $dimension, $x, $y, $z];
        $this->data->remove($id);

        try{
            $this->data->save();
        }catch(Throwable $error){
            $this->data->set($id, $entry);
            throw $error;
        }

        unset($this->handles[$key]);
        $this->removed[$id] = $entry;
        return self::positionPacket($id, $entry, true);
    }

    public function has(int $id) : bool{
        return $this->data->has($id);
    }

    public function getPacket(World $world, int $id) : PositionTrackingDBServerBroadcastPacket{
        $removed = isset($this->removed[$id]);
        $entry = $this->removed[$id] ?? ($this->data->has($id) ? $this->data->getArray($id) : null);

        if($entry !== null && $entry[0] === $world->getOverworld()->getName()){
            return self::positionPacket($id, $entry, $removed);
        }

        return PositionTrackingDBServerBroadcastPacket::create(PositionTrackingDBServerBroadcastPacket::ACTION_NOT_FOUND, $id);
    }

    /** @param array{string, int, int, int, int} $entry */
    private static function positionPacket(int $id, array $entry, bool $removed = false) : PositionTrackingDBServerBroadcastPacket{
        [, $dimension, $x, $y, $z] = $entry;
        $nbt = new CompoundTag()
            ->setByte("version", 1)
            ->setInt("dim", $dimension)
            ->setString("id", sprintf("0x%08X", $id))
            ->setTag("pos", new ListTag([new IntTag($x), new IntTag($y), new IntTag($z)]))
            ->setByte("status", $removed ? 2 : 0);

        return PositionTrackingDBServerBroadcastPacket::create($removed ? PositionTrackingDBServerBroadcastPacket::ACTION_DESTROY : PositionTrackingDBServerBroadcastPacket::ACTION_UPDATE, $id, $nbt);
    }
}
