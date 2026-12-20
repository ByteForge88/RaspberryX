<?php

declare(strict_types=1);

namespace raspberry\world;

use raspberry\Server;

use raspberry\block\BlockCollision;
use raspberry\block\BlockIds;
use raspberry\block\BlockLoot;
use raspberry\block\BlockStateIds;
use raspberry\block\BlockSupport;
use raspberry\block\Fire;
use raspberry\block\InfestedBlocks;
use raspberry\block\TNT;
use raspberry\block\entity\Lectern;

use raspberry\entity\Entity;
use raspberry\entity\Living;
use raspberry\entity\Vehicle;
use raspberry\entity\damage\DamageSource;
use raspberry\entity\monster\Creeper;
use raspberry\entity\object\FallingBlock;
use raspberry\entity\object\ItemEntity;
use raspberry\entity\object\Painting;
use raspberry\entity\object\PrimedTNT;
use raspberry\entity\object\TNTMinecart;
use raspberry\entity\projectile\Fireball;
use raspberry\entity\projectile\WindCharge;

use raspberry\event\block\BlockIgniteEvent;
use raspberry\event\world\ExplosionEvent;

use raspberry\item\Item;

use raspberry\math\Vector3;

use raspberry\native\Native;

use raspberry\network\mcpe\protocol\LevelEventPacket;
use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\types\LevelEvent;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;
use raspberry\network\mcpe\protocol\types\ParticleType;

use raspberry\player\GameMode;
use raspberry\player\Player;

use FFI;
use RuntimeException;
use UnexpectedValueException;

use function count;
use function dirname;
use function file_get_contents;
use function is_array;
use function json_decode;
use function max;
use function mt_getrandmax;
use function mt_rand;
use function sqrt;
use function strlen;
use function unpack;
use function usort;

use const JSON_THROW_ON_ERROR;

class Explosion{

    private const float DEFAULT_RESISTANCE = 6.0;

    private static bool $taught = false;

    private World $world;

    private Vector3 $center;

    private float $radius;

    private ?Entity $source;

    private float $dropChance;

    private bool $blockBreaking = true;

    private bool $respawnBlock = false;

    private bool $causesFire = false;

    private float $windBurstForce = 0.0;

    public function __construct(World $world, Vector3 $center, float $radius, ?Entity $source = null, float $dropChance = 1.0){
        $this->world = $world;
        $this->center = $center;
        $this->radius = $radius;
        $this->source = $source;
        $this->dropChance = $dropChance;
    }

    public static function fromRespawnBlock(World $world, Vector3 $center) : self{
        $explosion = new self($world, $center, 5.0);
        $explosion->respawnBlock = true;
        $explosion->causesFire = true;
        return $explosion;
    }

    /**
     * @internal
     */
    public static function fromMace(Player $player, Vector3 $center, int $level) : self{
        $explosion = new self($player->getWorld(), $center, 3.2, $player);
        $explosion->blockBreaking = false;
        $explosion->windBurstForce = match($level){
            2 => 1.8,
            3 => 2.28,
            default => 1.2
        };
        return $explosion;
    }

    /**
     * Whether the blast breaks blocks, or only hurts and pushes things.
     */
    public function setBlockBreaking(bool $blockBreaking) : void{
        $this->blockBreaking = $blockBreaking;
    }

    public function setCausesFire(bool $causesFire) : void{
        $this->causesFire = $causesFire;
    }

    private static function teach() : void{
        if(self::$taught){
            return;
        }

        $path = dirname(__DIR__, 3) . "/resources/vanilla/block_resistance.json";
        $contents = @file_get_contents($path);

        if($contents === false){
            throw new RuntimeException("Cannot read block blast resistance: {$path}");
        }

        $data = json_decode($contents, true, 8, JSON_THROW_ON_ERROR);

        if(!is_array($data) || !is_array($data["blocks"] ?? null)){
            throw new UnexpectedValueException("Block blast resistance has an invalid layout: {$path}");
        }

        $server = Server::getInstance();
        $registry = $server->getBlockStateRegistry();
        $custom = $server->getCustomContent();
        $entries = [];

        foreach($registry->getBlockNames() as $name){
            $resistance = $custom->getBlastResistance($name) ?? (float) ($data["blocks"][$name] ?? self::DEFAULT_RESISTANCE);

            foreach($registry->getAllStates($name) as $state){
                $entries[] = [BlockStateIds::get($state), $resistance, BlockCollision::isSolid($state) ? 1 : 0];
            }
        }

        $count = count($entries);
        $ffi = Native::get();
        $states = $ffi->new("uint32_t[{$count}]");
        $resistances = $ffi->new("float[{$count}]");
        $solids = $ffi->new("uint8_t[{$count}]");

        foreach($entries as $i => [$id, $resistance, $solid]){
            $states[$i] = $id;
            $resistances[$i] = $resistance;
            $solids[$i] = $solid;
        }

        $ffi->rx_explosion_blocks($states, $resistances, $solids, $count, BlockStateIds::get($registry->getDefaultState(BlockIds::AIR)));
        self::$taught = true;
    }

    public function explode() : void{
        self::teach();

        $world = $this->world;
        $center = $this->center;
        $diameter = $this->radius * 2;
        $ffi = Native::get();

        $handles = [];
        $reach = (int) (($diameter + 2) / 16) + 1;

        for($cx = $center->getChunkX() - $reach; $cx <= $center->getChunkX() + $reach; ++$cx){
            for($cz = $center->getChunkZ() - $reach; $cz <= $center->getChunkZ() + $reach; ++$cz){
                $chunk = $world->getChunk($cx, $cz);

                if($chunk !== null){
                    $handles[] = [$cx, $cz, $chunk->getHandle()];
                }
            }
        }

        if($handles === []){
            return;
        }

        $near = [];

        foreach($world->getEntities() as $entity){
            $margin = $this->respawnBlock ? max(1.0, $entity->getWidth() / 2) : 1.0;

            if($entity !== $this->source && !$entity->isClosed() && $entity->getPosition()->distance($center) <= $diameter + $margin){
                $near[] = $entity;
            }
        }

        $chunkCount = count($handles);
        $chunks = $ffi->new("uint64_t[{$chunkCount}]");
        $positions = $ffi->new("int32_t[" . ($chunkCount * 2) . "]");

        foreach($handles as $i => [$cx, $cz, $handle]){
            $chunks[$i] = $handle;
            $positions[$i * 2] = $cx;
            $positions[$i * 2 + 1] = $cz;
        }

        $boxCount = count($near);
        $boxes = $ffi->new("double[" . max(1, $boxCount * 6) . "]");
        $exposures = $ffi->new("float[" . max(1, $boxCount) . "]");

        foreach($near as $i => $entity){
            $position = $entity->getPosition();
            $half = $entity->getWidth() / 2;

            foreach([$position->x - $half, $position->y, $position->z - $half, $position->x + $half, $position->y + $entity->getHeight(), $position->z + $half] as $j => $value){
                $boxes[$i * 6 + $j] = $value;
            }
        }

        $out = $ffi->new("char*");
        $length = $ffi->new("size_t");

        $fires = $this->causesFire && $this->blockBreaking;
        $solve = $fires ? "rx_explode_fire" : "rx_explode";

        if($ffi->$solve($chunks, $positions, $chunkCount, $center->x, $center->y, $center->z, $this->radius, mt_rand(), $boxes, $boxCount, $exposures, FFI::addr($out), FFI::addr($length)) !== 1){
            return;
        }

        $data = Native::take($out, $length->cdata);
        $offset = $fires ? 4 : 0;
        $blockEnd = $fires ? 4 + unpack("Vcount", $data)["count"] * 12 : strlen($data);
        $blocks = [];

        $wind = $this->source instanceof WindCharge ? $this->source : null;

        if($this->blockBreaking && $wind === null){
            for(; $offset < $blockEnd; $offset += 12){
                $block = unpack("lx/ly/lz", $data, $offset);
                $blocks[] = new Vector3($block["x"], $block["y"], $block["z"]);
            }
        }

        $event = new ExplosionEvent($world, $center, $this->radius, $this->source, $blocks, $this->dropChance);
        $event->call();

        if($event->isCancelled()){
            return;
        }

        if($wind !== null || $this->windBurstForce > 0.0){
            foreach($near as $i => $entity){
                $this->pushWithWind($entity, $exposures[$i]);
            }

            $wind?->activateBlocks($center);
            $world->broadcastPacket($center->getFloorX(), $center->getFloorZ(), LevelEventPacket::create(LevelEvent::PARTICLES_WIND_EXPLOSION, $center->x, $center->y, $center->z, $wind !== null ? 1 : 3));
            $world->broadcastPacket($center->getFloorX(), $center->getFloorZ(), LevelSoundEventPacket::create(LevelSoundEvent::WIND_CHARGE_BURST, $center->x, $center->y, $center->z));
            return;
        }

        $this->dropChance = $event->getDropChance();

        foreach($near as $i => $entity){
            $this->hit($entity, $exposures[$i]);
        }

        $decay = match(true){
            $this->respawnBlock => true,
            $this->source instanceof PrimedTNT, $this->source instanceof TNTMinecart => $world->getGameRules()->getBool(GameRules::TNT_EXPLOSION_DROP_DECAY),
            $this->source instanceof Creeper => true,
            default => false
        };
        $survival = $decay && $this->radius > 1.0 ? 1.0 / $this->radius : 1.0;

        $blocks = $event->getBlocks();
        // Break crops and other blocks supported from below in descending order.
        usort($blocks, static fn(Vector3 $left, Vector3 $right) : int => $right->getFloorY() <=> $left->getFloorY());

        // Break mounted blocks before their supports, starting at the bottom of hanging chains.
        for($i = count($blocks) - 1; $i >= 0; --$i){
            $block = $blocks[$i];
            [$x, $y, $z] = [$block->getFloorX(), $block->getFloorY(), $block->getFloorZ()];

            if(BlockSupport::isMountedOrHanging($world->getBlock($x, $y, $z))){
                $this->breakBlock($x, $y, $z, $survival);
                unset($blocks[$i]);
            }
        }

        foreach($blocks as $block){
            $this->breakBlock($block->getFloorX(), $block->getFloorY(), $block->getFloorZ(), $survival);
        }

        if($fires){
            $this->startFires($data, $blockEnd);
        }

        $useLegacyParticle = !$this->respawnBlock && !($this->source instanceof PrimedTNT) && !($this->source instanceof Fireball);

        if(!$useLegacyParticle){
            $world->broadcastPacket($center->getFloorX(), $center->getFloorZ(), LevelEventPacket::create(LevelEvent::PARTICLES_EXPLOSION, $center->x, $center->y, $center->z, (int) $this->radius));
        }

        $world->broadcastPacket($center->getFloorX(), $center->getFloorZ(), LevelSoundEventPacket::create(LevelSoundEvent::EXPLODE, $center->x, $center->y, $center->z));

        if($useLegacyParticle){
            $particle = $this->radius >= 2.0 ? ParticleType::HUGE_EXPLOSION : ParticleType::LARGE_EXPLODE;
            $world->broadcastPacket($center->getFloorX(), $center->getFloorZ(), LevelEventPacket::create(LevelEvent::PARTICLE_LEGACY_EVENT | $particle, $center->x, $center->y, $center->z));
        }
    }

    private function startFires(string $data, int $offset) : void{
        $world = $this->world;

        for($size = strlen($data); $offset < $size; $offset += 12){
            if(mt_rand(0, 2) !== 0){
                continue;
            }

            $position = unpack("lx/ly/lz", $data, $offset);
            [$x, $y, $z] = [$position["x"], $position["y"], $position["z"]];

            if($y <= $world->getMinY() || $y > $world->getMaxY() || !$world->isChunkLoaded($x >> 4, $z >> 4) ||
                $world->getBlock($x, $y, $z)->getName() !== BlockIds::AIR || $world->getSecondaryBlock($x, $y, $z)->getName() !== BlockIds::AIR ||
                !BlockCollision::isFullCube($world->getBlock($x, $y - 1, $z))){
                continue;
            }

            BlockIgniteEvent::ignite($world, $x, $y, $z, Fire::stateAt($world, $x, $y, $z), BlockIgniteEvent::CAUSE_EXPLOSION, source: $this->center);
        }
    }

    private function pushWithWind(Entity $entity, float $exposure) : void{
        if(!$entity instanceof Living || !$entity->isAlive() || ($entity instanceof Player && ($entity->getGameMode() === GameMode::SPECTATOR || $entity->isFlying()))){
            return;
        }

        $fromMace = $this->windBurstForce > 0.0;

        if($fromMace && $entity instanceof Player && (!$entity->isSpawned() ||
            !$entity->getServer()->isPvpEnabled() || !$this->world->getGameRules()->getBool(GameRules::PVP))){
            return;
        }

        $position = $entity->getPosition();
        $body = $fromMace ? $position->add(0, $entity->getHeight() / 2.0, 0) : $entity->getEyePosition();
        $radius = $this->radius * 2;
        $distance = ($fromMace ? $body : $position)->distance($this->center);
        $force = $fromMace ? $this->windBurstForce : WindCharge::BURST_KNOCKBACK;
        $push = (1 - $distance / $radius) * $exposure * $force * (1 - $entity->getKnockbackResistance());

        if($push <= 0.0){
            return;
        }

        [$x, $y, $z] = [$body->x - $this->center->x, $body->y - $this->center->y, $body->z - $this->center->z];
        $length = sqrt($x * $x + $y * $y + $z * $z);
        $scale = $length > 0.0 ? $push / $length : 0.0;
        $motion = $entity->getMotion()->add($x * $scale, $y * $scale, $z * $scale);

        if(!$fromMace && $entity instanceof Player && $y > 0.0){
            $entity->applyWindChargeMotion($motion);
        }else{
            $entity->setMotion($motion);
        }
    }

    private function hit(Entity $entity, float $exposure) : void{
        $diameter = $this->radius * 2;
        $position = $entity->getPosition();
        $distance = $position->distance($this->center);

        if($this->respawnBlock){
            $distance = max(0.0, $distance - $entity->getWidth() / 2);
        }

        if($distance > $diameter){
            return;
        }

        $impact = (1.0 - $distance / $diameter) * $exposure;

        if($impact <= 0.0){
            return;
        }

        if($entity instanceof ItemEntity){
            $entity->close();
            return;
        }

        if($entity instanceof Painting){
            $entity->destroy(true);
            return;
        }

        $damage = ($impact * $impact + $impact) / 2 * 7 * $diameter + 1;

        if(!$this->respawnBlock){
            $damage = (float) (int) $damage;
        }

        if($entity instanceof Vehicle){
            $entity->hurtByExplosion($damage);
            return;
        }

        $target = $entity instanceof Living ? $entity->getEyePosition() : $position;
        $dx = $target->x - $this->center->x;
        $dy = $target->y - $this->center->y;
        $dz = $target->z - $this->center->z;
        $length = sqrt($dx * $dx + $dy * $dy + $dz * $dz);

        if($length > 0.0){
            [$dx, $dy, $dz] = [$dx / $length, $dy / $length, $dz / $length];
        }

        if($entity instanceof Living){
            if(!$entity->isAlive()){
                return;
            }

            $cause = $this->source instanceof PrimedTNT || $this->source === null ? DamageSource::CAUSE_BLOCK_EXPLOSION : DamageSource::CAUSE_ENTITY_EXPLOSION;
            $attacker = $cause === DamageSource::CAUSE_ENTITY_EXPLOSION ? $this->source : null;
            if($attacker instanceof Fireball){
                $attacker = $attacker->getOwner() ?? $attacker;

                if($entity instanceof Player && $attacker instanceof Player && $entity !== $attacker &&
                    (!$this->world->getGameRules()->getBool(GameRules::PVP) || !$attacker->getNetworkSession()->getServer()->isPvpEnabled())){
                    return;
                }
            }

            $source = new DamageSource($cause, $damage, $attacker);
            $entity->damage($source);

            $push = $impact * (1 - $entity->getKnockbackResistance());
            if($source->wasBlocked()){
                $push *= 0.5;
            }
            $motion = $entity->getMotion();
            $entity->setMotion(new Vector3($motion->x + $dx * $push, $motion->y + $dy * $push, $motion->z + $dz * $push));
        }elseif($entity instanceof PrimedTNT || $entity instanceof FallingBlock){
            $motion = $entity->getMotion();
            $entity->setMotion(new Vector3($motion->x + $dx * $impact, $motion->y + $dy * $impact, $motion->z + $dz * $impact));
        }
    }

    private function breakBlock(int $x, int $y, int $z, float $survival) : void{
        $world = $this->world;
        $block = $world->getBlock($x, $y, $z);

        if($block->getName() === BlockIds::AIR){
            return;
        }

        if($block->getName() === BlockIds::TNT){
            TNT::ignite($world, $x, $y, $z, TNT::chainFuse(), playFuseSound: false);
            return;
        }

        $center = new Vector3($x + 0.5, $y + 0.5, $z + 0.5);
        $drops = $world->getGameRules()->getBool(GameRules::DO_TILE_DROPS);
        $entity = $world->getBlockEntity($x, $y, $z);

        $contents = $entity?->onBreak($world) ?? [];

        if(!($entity instanceof Lectern)){
            foreach($contents as $content){
                $world->dropItem($center, $content);
            }
        }

        if($drops && $this->dropChance > 0.0 && ($this->dropChance >= 1.0 || mt_rand() / mt_getrandmax() < $this->dropChance)){
            $items = BlockLoot::getDrops($block, Item::air(), anyTool: true);
            $chance = BlockLoot::getExplosionDropChance($block, $survival);

            foreach($entity?->getDrops($items) ?? $items as $item){
                if($chance < 1.0){
                    $kept = 0;

                    for($i = 0, $count = $item->getCount(); $i < $count; ++$i){
                        if(mt_rand() / mt_getrandmax() < $chance){
                            ++$kept;
                        }
                    }

                    if($kept === 0){
                        continue;
                    }

                    $item = (clone $item)->setCount($kept);
                }

                $world->dropItem($center, $item);
            }
        }

        $world->setBlock($x, $y, $z, Server::getInstance()->getBlockStateRegistry()->getDefaultState(BlockIds::AIR));

        if(InfestedBlocks::isInfested($block)){
            InfestedBlocks::release($world, $x, $y, $z);
        }
    }
}