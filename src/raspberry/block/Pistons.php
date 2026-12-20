<?php

declare(strict_types=1);

namespace raspberry\block;

use raspberry\Server;

use raspberry\block\entity\BlockEntityFactory;
use raspberry\block\entity\Chest;
use raspberry\block\entity\MovingBlock;
use raspberry\block\entity\PistonArm;
use raspberry\block\redstone\RedstoneSignal;
use raspberry\block\redstone\RedstoneUpdater;

use raspberry\entity\Living;
use raspberry\entity\object\Boat;
use raspberry\entity\object\Cushion;
use raspberry\entity\object\FallingBlock;
use raspberry\entity\object\ItemEntity;
use raspberry\entity\object\PrimedTNT;
use raspberry\entity\object\ThrownPotion;
use raspberry\entity\projectile\Projectile;

use raspberry\math\Facing;
use raspberry\math\Vector3;

use raspberry\nbt\tag\CompoundTag;

use raspberry\network\mcpe\protocol\LevelSoundEventPacket;
use raspberry\network\mcpe\protocol\types\LevelSoundEvent;

use raspberry\player\Player;

use raspberry\world\World;

use function abs;
use function array_reverse;
use function floor;
use function max;
use function min;
use function preg_match;
use function str_ends_with;

class Pistons{

    public const int PUSH_LIMIT = 12;

    private const string IMMOVABLE = '/^minecraft:(obsidian|crying_obsidian|reinforced_deepslate|respawn_anchor|beacon|enchanting_table|ender_chest|grindstone|jukebox|lodestone|' .
    'mob_spawner|trial_spawner|vault|end_gateway|end_portal|end_portal_frame|portal|(calibrated_)?sculk_sensor|sculk_catalyst|sculk_shrieker|creaking_heart|light_block_\d+|' .
    'structure_block|structure_void|jigsaw|barrier|bedrock|border_block|allow|deny|(chain_|repeating_)?command_block|moving_block|(sticky_)?piston_arm_collision)$/D';

    private const string BREAKS = '/^minecraft:(\w+_skull|(zombie|player|creeper|dragon|piglin)_head|flower_pot|dragon_egg|chorus_plant|chorus_flower|pointed_dripstone|big_dripleaf|decorated_pot)$/D';

    private const string LIQUIDS = '/^minecraft:(flowing_)?(water|lava)$|^minecraft:bubble_column$/D';

    private const string PUSH_ONLY = '/glazed_terracotta$/D';

    private const float REACH = 16.0;

    private const float HONEY_INSET = 1.0 / 16.0;
    private const float HONEY_TOP_TOLERANCE = 0.04;

    public static function isPiston(string $name) : bool{
        return $name === BlockIds::PISTON || $name === BlockIds::STICKY_PISTON;
    }

    public static function isHead(string $name) : bool{
        return $name === BlockIds::PISTON_ARM_COLLISION || $name === BlockIds::STICKY_PISTON_ARM_COLLISION;
    }

    public static function isSticky(BlockState $block) : bool{
        return $block->getName() === BlockIds::SLIME || $block->getName() === BlockIds::HONEY_BLOCK;
    }

    public static function canStick(BlockState $first, BlockState $second) : bool{
        $a = $first->getName();
        $b = $second->getName();

        if(($a === BlockIds::SLIME && $b === BlockIds::HONEY_BLOCK) || ($a === BlockIds::HONEY_BLOCK && $b === BlockIds::SLIME)){
            return false;
        }

        return self::isSticky($first) || self::isSticky($second);
    }

    //bedrock stores the horizontal sides of a piston turned around
    public static function getFacing(BlockState $block) : int{
        $value = (int) $block->getProperty(BlockProperties::FACING_DIRECTION);

        return Facing::isHorizontal($value) ? Facing::opposite($value) : $value;
    }

    public static function breaksWhenPushed(BlockState $block) : bool{
        $name = $block->getName();

        if(Rails::isRail($name) || $block->hasProperty(BlockProperties::CANDLES)){
            return false;
        }

        return !BlockCollision::isSolid($block) || BlockSupport::needsSupport($block) || preg_match(self::BREAKS, $name) === 1;
    }

    public static function canMove(World $world, int $x, int $y, int $z, BlockState $block, bool $allowDestroy, bool $forward) : bool{
        $name = $block->getName();

        if(self::isPiston($name)){
            $arm = $world->getBlockEntity($x, $y, $z);

            return !$arm instanceof PistonArm || $arm->getState() === PistonArm::RETRACTED;
        }

        if(preg_match(self::IMMOVABLE, $name) === 1){
            return false;
        }

        if(preg_match(self::LIQUIDS, $name) === 1 || self::breaksWhenPushed($block)){
            return $allowDestroy;
        }

        if(!BlockBreakInfo::get($name)->isBreakable()){
            return false;
        }

        return preg_match(self::PUSH_ONLY, $name) !== 1 || $forward;
    }

    public static function isPowered(RedstoneSignal $signal, int $x, int $y, int $z, int $facing) : bool{
        foreach(Facing::ALL as $face){
            if($face !== $facing && $signal->getPowerFrom($x, $y, $z, $face) > 0){
                return true;
            }
        }

        return false;
    }

    public static function wantsToMove(World $world, RedstoneSignal $signal, int $x, int $y, int $z, BlockState $piston) : bool{
        $arm = $world->getBlockEntity($x, $y, $z);

        if($arm instanceof PistonArm && $arm->isMoving()){
            return false;
        }

        $extended = $arm instanceof PistonArm ? $arm->getState() === PistonArm::EXTENDED : self::hasHead($world, $x, $y, $z, $piston);

        return self::isPowered($signal, $x, $y, $z, self::getFacing($piston)) !== $extended;
    }

    public static function act(World $world, RedstoneSignal $signal, int $x, int $y, int $z, BlockState $piston, ?bool $powered = null) : void{
        $arm = self::getArm($world, $x, $y, $z, $piston);

        if($arm->isMoving()){
            return;
        }

        $facing = self::getFacing($piston);
        $powered ??= self::isPowered($signal, $x, $y, $z, $facing);

        if($powered && $arm->getState() === PistonArm::RETRACTED){
            self::extend($world, $x, $y, $z, $piston, $facing, $arm);
        }elseif(!$powered && $arm->getState() === PistonArm::EXTENDED){
            self::retract($world, $x, $y, $z, $piston, $facing, $arm);
        }
    }

    public static function isMovedBy(World $world, MovingBlock $moving) : bool{
        [$x, $y, $z] = [$moving->getPistonX(), $moving->getPistonY(), $moving->getPistonZ()];

        if(!$world->isChunkLoaded($x >> 4, $z >> 4)){
            return false;
        }

        $arm = $world->getBlockEntity($x, $y, $z);

        return $arm instanceof PistonArm && $arm->isMoving();
    }

    public static function finish(World $world, PistonArm $arm) : void{
        [$x, $y, $z] = [$arm->getX(), $arm->getY(), $arm->getZ()];
        $piston = $world->getBlock($x, $y, $z);
        if(self::isPiston($piston->getName())){
            $facing = self::getFacing($piston);
            [$dx, $dy, $dz] = Facing::offset($arm->isExtending() ? $facing : Facing::opposite($facing));

            foreach($arm->getAttached() as [$bx, $by, $bz]){
                $moving = $world->getBlockEntity($bx + $dx, $by + $dy, $bz + $dz);

                if($moving instanceof MovingBlock && $moving->belongsTo($arm)){
                    self::settle($world, $moving);
                }
            }
        }

        $arm->finish();

        if($world->getBlockEntity($x, $y, $z) === $arm){
            $world->sendBlockEntity($arm);
            $world->getRedstoneUpdater()->onPistonSettled($x, $y, $z, $piston);
        }
    }

    public static function settle(World $world, MovingBlock $moving) : void{
        [$x, $y, $z] = [$moving->getX(), $moving->getY(), $moving->getZ()];

        if($world->getBlockEntity($x, $y, $z) !== $moving || $world->getBlock($x, $y, $z)->getName() !== BlockIds::MOVING_BLOCK){
            return;
        }

        $world->setBlock($x, $y, $z, $moving->getBlock());
        $nbt = $moving->getEntityData();

        if($nbt === null || $world->getBlock($x, $y, $z)->getName() !== $moving->getBlock()->getName()){
            return;
        }

        $entity = BlockEntityFactory::load($nbt->setInt("x", $x)->setInt("y", $y)->setInt("z", $z));

        if($entity !== null){
            $world->addBlockEntity($entity);
        }
    }

    public static function pushEntities(World $world, PistonArm $arm) : void{
        [$x, $y, $z] = [$arm->getX(), $arm->getY(), $arm->getZ()];
        $piston = $world->getBlock($x, $y, $z);

        if(!self::isPiston($piston->getName())){
            return;
        }

        $facing = self::getFacing($piston);
        $extending = $arm->isExtending();
        $direction = $extending ? $facing : Facing::opposite($facing);
        [$dx, $dy, $dz] = Facing::offset($direction);
        $axis = $dx !== 0 ? 0 : ($dy !== 0 ? 1 : 2);
        $sign = [$dx, $dy, $dz][$axis];
        $lastStep = $arm->getProgress() === ($extending ? 1.0 : 0.0);
        //Moving blocks collide at their source on the first step and at their destination on the last.
        $shift = $lastStep ? 1 : 0;
        $shapes = [];
        $nextShapes = [];
        $honey = [];

        foreach($arm->getAttached() as [$bx, $by, $bz]){
            $moving = $world->getBlockEntity($bx + $dx, $by + $dy, $bz + $dz);

            if(!$moving instanceof MovingBlock || !$moving->belongsTo($arm)){
                continue;
            }

            $block = $moving->getBlock();
            $slime = $block->getName() === BlockIds::SLIME;

            if($dy === 0 && $block->getName() === BlockIds::HONEY_BLOCK){
                //Retracting honey checks for riders at its destination on the final step.
                $riderShift = !$extending && $lastStep ? 1 : 0;
                $honey[] = [$bx + $dx * $riderShift, $by, $bz + $dz * $riderShift];
            }

            foreach(self::getCollisionBoxes($block) as $box){
                $shapes[] = [self::offsetBox($box, $bx + $dx * $shift, $by + $dy * $shift, $bz + $dz * $shift), $slime];

                if(!$lastStep){
                    $nextShapes[] = [self::offsetBox($box, $bx + $dx, $by + $dy, $bz + $dz), $slime];
                }
            }
        }

        if($extending){
            $step = $arm->getProgress();

            foreach(BlockCollision::getPistonHeadBoxes($facing) as $box){
                $shapes[] = [self::offsetBox($box, $x + $dx * $step, $y + $dy * $step, $z + $dz * $step), false];

                if(!$lastStep){
                    $nextShapes[] = [self::offsetBox($box, $x + $dx, $y + $dy, $z + $dz), false];
                }
            }
        }

        if($shapes === []){
            return;
        }

        //A client can report the final step before the server ticks the arm again.
        $playerShapes = [...$shapes, ...$nextShapes];

        foreach($world->getEntities() as $entity){
            if($entity->isClosed() || ($entity instanceof Player && (!$entity->isSpawned() || $entity->isDead() ||
                $entity->isSleeping() || $entity->getVehicle() !== null || $entity->getNetworkSession()->isChangingDimension()))){
                continue;
            }

            $position = $entity->getPosition();

            if(abs($position->x - $x) > self::REACH || abs($position->y - $y) > self::REACH || abs($position->z - $z) > self::REACH){
                continue;
            }

            $half = ($entity instanceof ItemEntity ? ItemEntity::SIZE : $entity->getWidth()) / 2;
            $height = $entity instanceof ItemEntity ? ItemEntity::SIZE : $entity->getHeight();

            if($entity instanceof Player){
                $height = match(true){
                    $entity->isSwimming() => 0.6,
                    $entity->isSneaking() => 1.5,
                    default => $height
                };
            }

            $bounds = [$position->x - $half, $position->y, $position->z - $half,
                $position->x + $half, $position->y + $height, $position->z + $half];
            $distance = self::getHoneyCarry($position, $honey, $dx, $dz, $lastStep);
            $launch = false;

            $collides = !$entity instanceof Player || $entity->getGameMode()->hasCollision();

            if($collides){
                foreach($entity instanceof Player ? $playerShapes : $shapes as [$box, $slime]){
                    if(!self::overlapsAcrossAxis($bounds, $box, $axis) || $bounds[$axis] >= $box[$axis + 3] || $bounds[$axis + 3] <= $box[$axis]){
                        continue;
                    }

                    $distance = max($distance, $sign > 0 ? $box[$axis + 3] - $bounds[$axis] : $bounds[$axis + 3] - $box[$axis]);
                    $launch = $launch || $slime;
                }
            }

            if($distance <= 0){
                continue;
            }

            if($entity instanceof Cushion){
                $entity->destroy(true);
                continue;
            }

            $offset = $collides ? $sign * self::clipPush($world, $arm, $bounds, $axis, $sign * $distance, $facing) : $distance;
            $displacement = new Vector3($dx * $offset, $dy * $offset, $dz * $offset);

            if($entity instanceof Player){
                //The Bedrock client simulates the push from the piston block actor updates.
                $entity->getMovementCheck()->onPistonPush($displacement, $launch ? new Vector3($dx, $dy, $dz) : null);
                continue;
            }

            if($offset !== 0.0){
                $entity->teleport($position->add($displacement->x, $displacement->y, $displacement->z));

                if($entity->getPosition()->equals($position)){
                    continue;
                }
            }

            if($launch && !$entity->isClosed() && $entity->getWorld() === $world &&
                ($entity instanceof Living || $entity instanceof ItemEntity || $entity instanceof Projectile ||
                    $entity instanceof Boat || $entity instanceof FallingBlock || $entity instanceof PrimedTNT || $entity instanceof ThrownPotion)){
                $entity->setMotion(new Vector3($dx, $dy, $dz));
            }
        }
    }

    /**
     * @param list<array{int, int, int}> $honey
     */
    private static function getHoneyCarry(Vector3 $position, array $honey, int $dx, int $dz, bool $lastStep) : float{
        foreach($honey as [$x, $y, $z]){
            $feet = $position->y - ($y + 1);
            $localX = $position->x - $x;
            $localZ = $position->z - $z;

            if($feet < 0.0 || $feet > self::HONEY_TOP_TOLERANCE || !self::isOverHoney($localX, $localZ)){
                continue;
            }

            //The first step can carry twice when the first half-step leaves the rider over the source.
            if(!$lastStep && self::isOverHoney($localX + $dx * PistonArm::STEP, $localZ + $dz * PistonArm::STEP)){
                return PistonArm::STEP * 2;
            }

            return PistonArm::STEP;
        }

        return 0.0;
    }

    private static function isOverHoney(float $x, float $z) : bool{
        return $x >= self::HONEY_INSET && $x <= 1.0 - self::HONEY_INSET && $z >= self::HONEY_INSET && $z <= 1.0 - self::HONEY_INSET;
    }

    /**
     * @return list<array{int, int, int, int, int, int}>
     */
    private static function getCollisionBoxes(BlockState $block) : array{
        $boxes = BlockCollision::getBoxes($block);

        if($boxes !== null){
            return $boxes;
        }

        $name = $block->getName();

        if($name === BlockIds::HONEY_BLOCK){
            return [[2, 0, 2, 30, 32, 30]];
        }

        if($block->hasProperty(BlockProperties::MINECRAFT_VERTICAL_HALF) && str_ends_with($name, "_slab") && !BlockCollision::isDoubleSlab($name)){
            return $block->getProperty(BlockProperties::MINECRAFT_VERTICAL_HALF) === "top" ?
                [[0, 16, 0, 32, 32, 32]] : [[0, 0, 0, 32, 16, 32]];
        }

        return BlockCollision::isSolid($block) ? [[0, 0, 0, 32, 32, 32]] : [];
    }

    /**
     * @param array{int, int, int, int, int, int} $box
     * @return array{float, float, float, float, float, float}
     */
    private static function offsetBox(array $box, float $x, float $y, float $z) : array{
        $scale = BlockCollision::BOX_SCALE;
        return [$x + $box[0] / $scale, $y + $box[1] / $scale, $z + $box[2] / $scale,
            $x + $box[3] / $scale, $y + $box[4] / $scale, $z + $box[5] / $scale];
    }

    /**
     * @param array{float, float, float, float, float, float} $first
     * @param array{float, float, float, float, float, float} $second
     */
    private static function overlapsAcrossAxis(array $first, array $second, int $axis) : bool{
        foreach([0, 1, 2] as $other){
            if($other !== $axis && ($first[$other] >= $second[$other + 3] || $first[$other + 3] <= $second[$other])){
                return false;
            }
        }

        return true;
    }

    /**
     * @param array{float, float, float, float, float, float} $bounds
     */
    private static function clipPush(World $world, PistonArm $arm, array $bounds, int $axis, float $delta, int $facing) : float{
        $sweep = $bounds;
        $sweep[$axis] += min(0.0, $delta);
        $sweep[$axis + 3] += max(0.0, $delta);
        [$dx, $dy, $dz] = Facing::offset($facing);
        [$headX, $headY, $headZ] = [$arm->getX() + $dx, $arm->getY() + $dy, $arm->getZ() + $dz];

        for($x = (int) floor($sweep[0]); $x <= (int) floor($sweep[3]); ++$x){
            for($z = (int) floor($sweep[2]); $z <= (int) floor($sweep[5]); ++$z){
                $chunk = $world->getChunk($x >> 4, $z >> 4);

                if($chunk === null){
                    continue;
                }

                for($y = max($world->getMinY(), (int) floor($sweep[1]) - 1); $y <= min($world->getMaxY(), (int) floor($sweep[4])); ++$y){
                    $block = $chunk->getBlock($x & 15, $y, $z & 15);
                    $moving = $block->getName() === BlockIds::MOVING_BLOCK ? $chunk->getBlockEntity($x & 15, $y, $z & 15) : null;

                    if(($moving instanceof MovingBlock && $moving->belongsTo($arm)) ||
                        ($x === $headX && $y === $headY && $z === $headZ && self::isHead($block->getName()))){
                        continue;
                    }

                    foreach(self::getCollisionBoxes($block) as $shape){
                        $box = self::offsetBox($shape, $x, $y, $z);

                        if(!self::overlapsAcrossAxis($bounds, $box, $axis)){
                            continue;
                        }

                        if($delta > 0 && $bounds[$axis + 3] <= $box[$axis]){
                            $delta = min($delta, $box[$axis] - $bounds[$axis + 3]);
                        }elseif($delta < 0 && $bounds[$axis] >= $box[$axis + 3]){
                            $delta = max($delta, $box[$axis + 3] - $bounds[$axis]);
                        }
                    }
                }
            }
        }

        return $delta;
    }

    public static function onBlockChanged(World $world, int $x, int $y, int $z, BlockState $old, BlockState $new) : void{
        $name = $old->getName();

        if($name === $new->getName()){
            return;
        }

        if(self::isPiston($name)){
            [$dx, $dy, $dz] = Facing::offset(self::getFacing($old));
            $head = $world->getBlock($x + $dx, $y + $dy, $z + $dz);

            if(self::isHead($head->getName()) && $head->getProperty(BlockProperties::FACING_DIRECTION) === $old->getProperty(BlockProperties::FACING_DIRECTION)){
                $world->setBlock($x + $dx, $y + $dy, $z + $dz, RedstoneUpdater::air());
            }
        }elseif(self::isHead($name)){
            [$dx, $dy, $dz] = Facing::offset(Facing::opposite(self::getFacing($old)));
            [$bx, $by, $bz] = [$x + $dx, $y + $dy, $z + $dz];
            $base = $world->getBlock($bx, $by, $bz);
            $arm = $world->getBlockEntity($bx, $by, $bz);

            if(self::isPiston($base->getName()) && $base->getProperty(BlockProperties::FACING_DIRECTION) === $old->getProperty(BlockProperties::FACING_DIRECTION) && $arm instanceof PistonArm && $arm->getState() === PistonArm::EXTENDED){
                BlockSupport::popOff($world, $bx, $by, $bz, $base);
            }
        }
    }

    private static function getArm(World $world, int $x, int $y, int $z, BlockState $piston) : PistonArm{
        $arm = $world->getBlockEntity($x, $y, $z);
        $sticky = $piston->getName() === BlockIds::STICKY_PISTON;

        if($arm instanceof PistonArm){
            $arm->setSticky($sticky);
            return $arm;
        }

        $arm = new PistonArm($x, $y, $z);
        $arm->setSticky($sticky);

        if(self::hasHead($world, $x, $y, $z, $piston)){
            $arm->setExtended();
        }

        $world->addBlockEntity($arm);
        return $arm;
    }

    private static function hasHead(World $world, int $x, int $y, int $z, BlockState $piston) : bool{
        [$dx, $dy, $dz] = Facing::offset(self::getFacing($piston));

        return self::isHead($world->getBlock($x + $dx, $y + $dy, $z + $dz)->getName());
    }

    private static function extend(World $world, int $x, int $y, int $z, BlockState $piston, int $facing, PistonArm $arm) : void{
        $structure = new PistonStructure($world, $x, $y, $z, $facing, true);

        if(!$structure->resolve()){
            return;
        }

        $arm->start(true);
        self::move($world, $x, $y, $z, $facing, $structure, $arm, true);

        [$dx, $dy, $dz] = Facing::offset($facing);
        $head = $piston->getName() === BlockIds::STICKY_PISTON ? BlockIds::STICKY_PISTON_ARM_COLLISION : BlockIds::PISTON_ARM_COLLISION;
        $world->setSecondaryBlock($x + $dx, $y + $dy, $z + $dz, RedstoneUpdater::air());
        $world->setBlock($x + $dx, $y + $dy, $z + $dz, Server::getInstance()->getBlockStateRegistry()->getDefaultState($head)->withProperty(BlockProperties::FACING_DIRECTION, $piston->getProperty(BlockProperties::FACING_DIRECTION)));
    }

    private static function retract(World $world, int $x, int $y, int $z, BlockState $piston, int $facing, PistonArm $arm) : void{
        $arm->start(false);

        [$dx, $dy, $dz] = Facing::offset($facing);

        if(self::isHead($world->getBlock($x + $dx, $y + $dy, $z + $dz)->getName())){
            $world->setBlock($x + $dx, $y + $dy, $z + $dz, RedstoneUpdater::air());
        }

        if($arm->isSticky()){
            $structure = new PistonStructure($world, $x, $y, $z, $facing, false);

            if($structure->resolve()){
                self::move($world, $x, $y, $z, $facing, $structure, $arm, false);
                return;
            }
        }

        $world->sendBlockEntity($arm);
    }

    private static function move(World $world, int $x, int $y, int $z, int $facing, PistonStructure $structure, PistonArm $arm, bool $extending) : void{
        [$dx, $dy, $dz] = Facing::offset($structure->getPushDirection());
        $moving = [];
        $attached = [];

        foreach($structure->getToPush() as [$bx, $by, $bz]){
            $moving[] = [$bx, $by, $bz, $world->getBlock($bx, $by, $bz), self::takeBlockEntity($world, $bx, $by, $bz)];
            $attached[] = [$bx, $by, $bz];
        }

        $arm->setAttached($attached);
        $world->sendBlockEntity($arm);

        foreach(array_reverse($structure->getToDestroy()) as [$bx, $by, $bz]){
            $block = $world->getBlock($bx, $by, $bz);

            if(preg_match(self::LIQUIDS, $block->getName()) === 1){
                $world->setBlock($bx, $by, $bz, RedstoneUpdater::air());
            }else{
                BlockSupport::popOff($world, $bx, $by, $bz, $block);
            }
        }

        $filled = [];
        $movingBlock = Server::getInstance()->getBlockStateRegistry()->getDefaultState(BlockIds::MOVING_BLOCK);

        foreach(array_reverse($moving) as [$bx, $by, $bz, $block, $nbt]){
            [$tx, $ty, $tz] = [$bx + $dx, $by + $dy, $bz + $dz];

            $world->setBlock($tx, $ty, $tz, $movingBlock);

            $entity = new MovingBlock($tx, $ty, $tz);
            $entity->setMoving($block, $nbt, $x, $y, $z, $extending);
            $world->addBlockEntity($entity);

            $filled["{$tx}:{$ty}:{$tz}"] = true;
        }

        [$fx, $fy, $fz] = Facing::offset($facing);

        foreach($moving as [$bx, $by, $bz]){
            $isHead = $extending && $bx === $x + $fx && $by === $y + $fy && $bz === $z + $fz;

            if(!$isHead && !isset($filled["{$bx}:{$by}:{$bz}"])){
                $world->setBlock($bx, $by, $bz, RedstoneUpdater::air());
            }
        }
    }

    private static function takeBlockEntity(World $world, int $x, int $y, int $z) : ?CompoundTag{
        $entity = $world->getBlockEntity($x, $y, $z);

        if($entity === null || $entity instanceof MovingBlock){
            return null;
        }

        foreach($entity->getViewers() as $player){
            $player->getNetworkSession()->getInventoryManager()?->closeWindow(true);
        }

        $pair = $entity instanceof Chest ? $entity->getPair() : null;

        if($entity instanceof Chest && $pair !== null){
            [$pairX, $pairZ] = $pair;
            $other = $world->isChunkLoaded($pairX >> 4, $pairZ >> 4) ? $world->getBlockEntity($pairX, $y, $pairZ) : null;
            $entity->unpair();

            if($other instanceof Chest){
                $other->unpair();
                $world->sendBlockEntity($other);
            }
        }

        return $entity->save();
    }

    /**
     * @internal
     */
    public static function playMovementSound(World $world, PistonArm $arm) : void{
        [$x, $y, $z] = [$arm->getX(), $arm->getY(), $arm->getZ()];
        $sound = $arm->isExtending() ? LevelSoundEvent::PISTON_OUT : LevelSoundEvent::PISTON_IN;
        $world->broadcastPacket($x, $z, LevelSoundEventPacket::create($sound, $x, $y, $z));
    }
}