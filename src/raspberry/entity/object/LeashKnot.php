<?php

declare(strict_types=1);

namespace raspberry\entity\object;

use raspberry\entity\Entity;
use raspberry\entity\Mob;

use raspberry\item\ItemIds;

use raspberry\math\Vector3;

use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use raspberry\player\Player;

use raspberry\world\World;

use function str_ends_with;

class LeashKnot extends Entity{

    public const string NETWORK_ID = "minecraft:leash_knot";

    /** @var array<int, Mob> */
    private array $mobs = [];

    private readonly int $x;

    private readonly int $y;

    private readonly int $z;

    private function __construct(World $world, int $x, int $y, int $z){
        $this->x = $x;
        $this->y = $y;
        $this->z = $z;

        parent::__construct($world, new Vector3($x + 0.5, $y + 0.5, $z + 0.5));
    }

    public static function isFence(string $name) : bool{
        return str_ends_with($name, "_fence");
    }

    public static function at(World $world, int $x, int $y, int $z) : ?self{
        if($y < $world->getMinY() || $y > $world->getMaxY() ||
            ($world->isChunkLoaded($x >> 4, $z >> 4) && !self::isFence($world->getBlock($x, $y, $z)->getName()))){
            return null;
        }

        return $world->getLeashKnot($x, $y, $z) ?? new self($world, $x, $y, $z);
    }

    public static function attachHeld(Player $player, int $x, int $y, int $z) : bool{
        $world = $player->getWorld();
        $center = new Vector3($x + 0.5, $y + 0.5, $z + 0.5);
        $knot = $world->getLeashKnot($x, $y, $z);
        $attached = false;

        foreach($world->getEntities() as $mob){
            if(!$mob instanceof Mob || !$mob->isAlive() || $mob->isClosed() || $mob->getLeashHolder() !== $player || !$mob->canLeashTo($center)){
                continue;
            }

            if($knot === null){
                $knot = self::at($world, $x, $y, $z);

                if($knot === null){
                    return false;
                }

                $knot->playSound(LevelSoundEvent::LEASHKNOT_PLACE);
            }

            $mob->setLeashHolder($knot);
            $attached = true;
        }

        return $attached;
    }

    /** @return array{int, int, int} */
    public function getFence() : array{
        return [$this->x, $this->y, $this->z];
    }

    public function getNetworkTypeId() : string{
        return self::NETWORK_ID;
    }

    public function getWidth() : float{
        return 0.6;
    }

    public function getHeight() : float{
        return 1.8;
    }

    /** @return array<int, Mob> */
    public function getLeashedMobs() : array{
        return $this->mobs;
    }

    /** @internal */
    public function addMob(Mob $mob) : void{
        $this->mobs[$mob->getId()] = $mob;
    }

    /** @internal */
    public function removeMob(Mob $mob) : void{
        unset($this->mobs[$mob->getId()]);

        if($this->mobs === []){
            $this->close();
        }
    }

    public function tick(int $currentTick) : void{
        if($this->closed || !$this->world->isChunkLoaded($this->x >> 4, $this->z >> 4)){
            return;
        }

        if(!self::isFence($this->world->getBlock($this->x, $this->y, $this->z)->getName())){
            $this->destroy();
        }elseif($this->viewers === [] || $currentTick % 20 === 0){
            $this->updateViewers();
        }
    }

    public function interact(Player $player) : bool{
        if($this->closed || $player->getWorld() !== $this->world){
            return false;
        }

        if($player->getInventory()->getItemInHand()->getId() === ItemIds::SHEARS){
            $player->wearHeld(1);
            $this->destroy();
            return true;
        }

        if(self::attachHeld($player, $this->x, $this->y, $this->z)){
            return true;
        }

        if($player->isSneaking()){
            return false;
        }

        $collected = false;

        foreach($this->mobs as $mob){
            if($mob->canLeashTo($player->getPosition())){
                $mob->setLeashHolder($player);
                $collected = true;
            }
        }

        if($collected){
            $this->playSound(LevelSoundEvent::LEAD_LEASH);
        }

        return $collected;
    }

    public function destroy() : void{
        if(!$this->closed){
            $this->playSound(LevelSoundEvent::LEASHKNOT_BREAK);
            $this->close();
        }
    }

    public function close() : void{
        if($this->closed){
            return;
        }

        parent::close();

        foreach($this->mobs as $mob){
            $mob->releaseLeash();
        }
    }

    private function playSound(string $sound) : void{
        $packet = LevelSoundEventPacket::create($sound, $this->position->x, $this->position->y, $this->position->z);
        $packet->entityType = self::NETWORK_ID;
        $this->world->broadcastPacket($this->x, $this->z, $packet);
    }
}