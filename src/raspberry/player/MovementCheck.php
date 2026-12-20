<?php

declare(strict_types=1);

namespace raspberry\player;

use raspberry\block\BlockCollision;
use raspberry\block\BlockIds;

use raspberry\entity\effect\Effect;

use raspberry\item\enchantment\Enchantment;

use raspberry\math\Vector3;

use raspberry\world\Chunk;

use function floor;
use function max;
use function min;
use function sqrt;

class MovementCheck{

    public const int OK = 0;

    public const int CORRECT = 1;

    public const int FLYING = 2;

    private const float BASE_SPEED = 0.7;

    private const float BURST = 2.0;

    private const float RIPTIDE_BURST = 4.0;

    private const float JUMP_HEIGHT = 1.25;
    private const float RISE_LEEWAY = 0.5;

    private const int FLOAT_TICKS = 80;

    private const float COLLISION_MARGIN = 0.001;

    private const int PISTON_INPUT_TICKS = 5;

    public const int GRACE_TICKS = 5;

    private Player $player;

    private float $allowance = self::BURST;

    private float $groundY;

    private int $floatTicks = 0;

    private int $graceTicks = self::GRACE_TICKS;

    private float $extraRise = 0.0;

    private float $extraSpeed = 0.0;

    private ?Vector3 $pistonOffset = null;

    private int $pistonExpires = 0;

    /** how long a bounce keeps its extra rise when the client still says it is on the ground */
    private int $bounceTicks = 0;

    private int $iceTicks = 1000;

    private int $lastTick = -1;

    public function __construct(Player $player){
        $this->player = $player;
        $this->groundY = $player->getPosition()->y;
    }

    /**
     * After a teleport, respawn or a change of game mode: the next moves start from scratch,
     * the first $grace ticks of them unchecked.
     */
    public function reset(int $grace = self::GRACE_TICKS) : void{
        $this->allowance = self::BURST;
        $this->groundY = $this->player->getPosition()->y;
        $this->floatTicks = 0;
        $this->graceTicks = $grace;
        $this->extraRise = 0.0;
        $this->extraSpeed = 0.0;
        $this->pistonOffset = null;
        $this->bounceTicks = 0;
    }

    /**
     * Something pushed the player: knockback, an explosion, a bounce.
     */
    public function onPushed(Vector3 $motion) : void{
        $horizontal = sqrt($motion->x * $motion->x + $motion->z * $motion->z);
        $this->extraSpeed = max($this->extraSpeed, $horizontal * 10);
        $this->extraRise = max($this->extraRise, max(0.0, $motion->y) * 8);
        $this->floatTicks = 0;
    }

    /**
     * @internal
     */
    public function onPistonPush(Vector3 $offset, ?Vector3 $launch) : void{
        $worldTick = $this->player->getWorld()->getCurrentTick();

        if($worldTick > $this->pistonExpires){
            $this->pistonOffset = null;
        }

        if(!$offset->equals(Vector3::zero())){
            $this->pistonOffset = new Vector3(
                $offset->x !== 0.0 ? $offset->x : ($this->pistonOffset?->x ?? 0.0),
                $offset->y !== 0.0 ? $offset->y : ($this->pistonOffset?->y ?? 0.0),
                $offset->z !== 0.0 ? $offset->z : ($this->pistonOffset?->z ?? 0.0)
            );
            $this->pistonExpires = $worldTick + self::PISTON_INPUT_TICKS;
        }

        if($launch !== null){
            $this->onPushed($launch);

            if($launch->y > 0.0){
                $this->onAirborneLaunch($launch->y * 8);
                $this->bounceTicks = self::PISTON_INPUT_TICKS;
            }
        }
    }

    /**
     * Gives a launch measured from midair room to reach its apex.
     *
     * @internal
     */
    public function onAirborneLaunch(float $height) : void{
        $rise = $this->player->getPosition()->y - $this->groundY;
        $this->extraRise = max($this->extraRise, $rise + $height);
    }

    /**
     * The player bounced off a slime block or a bed and goes back up about $height blocks.
     */
    public function onBounce(float $height) : void{
        $this->extraRise = max($this->extraRise, $height);
        $this->bounceTicks = 2;
        $this->floatTicks = 0;
    }

    /**
     * @param int  $tick     the client's input tick
     * @param bool $onGround the client stands on something
     * @param bool $gliding  the client glides with an elytra
     */
    public function check(Vector3 $from, Vector3 $to, int $tick, bool $onGround, bool $gliding, bool $allowFlying) : int{
        $ticks = $this->lastTick < 0 ? 1 : max(1, min(20, $tick - $this->lastTick));
        $this->lastTick = $tick;

        $player = $this->player;
        $mode = $player->getGameMode();

        if(($mode->allowsFlying() && $player->getAllowFlight()) || $player->isFlying()){
            $this->reset(0);
            return self::OK;
        }

        if($gliding){
            if($mode->hasCollision() && $this->collides($to, true) && !$this->collides($from, true)){
                return self::CORRECT;
            }

            $this->reset(0);
            return self::OK;
        }

        if($this->graceTicks > 0){
            $this->graceTicks -= $ticks;
            $this->groundY = min($this->groundY, $to->y);
            return self::OK;
        }

        $surroundings = $this->surroundings($to);
        $dx = $to->x - $from->x;
        $dy = $to->y - $from->y;
        $dz = $to->z - $from->z;
        $pushedUp = 0.0;

        if($this->pistonOffset !== null && $player->getWorld()->getCurrentTick() > $this->pistonExpires){
            $this->pistonOffset = null;
        }

        if($this->pistonOffset !== null){
            $pushedX = self::usedPistonOffset($dx, $this->pistonOffset->x);
            $pushedY = self::usedPistonOffset($dy, $this->pistonOffset->y);
            $pushedZ = self::usedPistonOffset($dz, $this->pistonOffset->z);
            $this->pistonOffset = $this->pistonOffset->add(-$pushedX, -$pushedY, -$pushedZ);
            $dx -= $pushedX;
            $dz -= $pushedZ;
            $pushedUp = max(0.0, $pushedY);
        }

        if($onGround || $surroundings["liquid"] || $surroundings["climbable"] || $surroundings["web"]){
            $this->groundY = $to->y;

            if($this->bounceTicks <= 0){
                $this->extraRise = 0.0;
            }
        }

        $this->bounceTicks -= $ticks;

        if($surroundings["ice"]){
            $this->iceTicks = 0;
        }else{
            $this->iceTicks += $ticks;
        }

        $effects = $player->getEffects();

        $moved = sqrt($dx * $dx + $dz * $dz);
        $limit = self::BASE_SPEED * (1 + 0.2 * $effects->getLevel(Effect::SPEED));

        if($this->iceTicks < 40){
            $limit *= 2.5;
        }

        if($surroundings["liquid"]){
            $boots = $player->getArmorInventory()->getBoots();
            $limit *= 1 + 0.5 * $boots->getEnchantmentLevel(Enchantment::DEPTH_STRIDER);
        }

        if($surroundings["soul"]){
            $limit *= 1 + 0.4 * $player->getArmorInventory()->getBoots()->getEnchantmentLevel(Enchantment::SOUL_SPEED);
        }

        $burst = $player->getItemUser()->isRiptiding() ? self::RIPTIDE_BURST : self::BURST;
        $this->allowance = min($burst, $this->allowance + $limit * $ticks + $this->extraSpeed) - $moved;
        $this->extraSpeed *= 0.8;

        if($this->allowance < 0){
            $this->allowance = 0.0;
            return self::CORRECT;
        }

        $rise = $to->y - $this->groundY;
        $maxRise = self::JUMP_HEIGHT + 0.75 * $effects->getLevel(Effect::JUMP_BOOST) + self::RISE_LEEWAY + $this->extraRise + $pushedUp;

        if($rise > $maxRise && !$effects->has(Effect::LEVITATION)){
            return self::CORRECT;
        }

        if($mode->hasCollision() && $this->collides($to) && !$this->collides($from)){
            return self::CORRECT;
        }

        if(!$onGround){
            $this->groundY += $pushedUp;
        }

        $falls = $dy < -0.01;

        if($onGround || $falls || $surroundings["liquid"] || $surroundings["climbable"] || $surroundings["web"] || $effects->has(Effect::LEVITATION) || $effects->has(Effect::SLOW_FALLING) || $this->standsNear($to)){
            $this->floatTicks = 0;
        }elseif(($this->floatTicks += $ticks) > self::FLOAT_TICKS){
            $this->floatTicks = 0;
            return $allowFlying ? self::OK : self::FLYING;
        }

        return self::OK;
    }

    private static function usedPistonOffset(float $moved, float $offset) : float{
        return $offset >= 0.0 ? min(max($moved, 0.0), $offset) : max(min($moved, 0.0), $offset);
    }

    /**
     * @return array{liquid: bool, climbable: bool, web: bool, ice: bool, soul: bool}
     */
    private function surroundings(Vector3 $position) : array{
        $found = ["liquid" => false, "climbable" => false, "web" => false, "ice" => false, "soul" => false];
        $world = $this->player->getWorld();
        $x = (int) floor($position->x);
        $z = (int) floor($position->z);

        foreach([-1, 0, 1, 2] as $dy){
            $y = (int) floor($position->y) + $dy;

            if($y < Chunk::MIN_Y || $y > Chunk::MAX_Y || !$world->isChunkLoaded($x >> 4, $z >> 4)){
                continue;
            }

            $name = $world->getBlock($x, $y, $z)->getName();

            match(true){
                $name === BlockIds::WATER, $name === BlockIds::FLOWING_WATER, $name === BlockIds::LAVA, $name === BlockIds::FLOWING_LAVA, $name === BlockIds::BUBBLE_COLUMN => $found["liquid"] = $dy >= 0 || $found["liquid"],
                $name === BlockIds::LADDER, $name === BlockIds::VINE, $name === BlockIds::SCAFFOLDING, $name === BlockIds::WEEPING_VINES, $name === BlockIds::TWISTING_VINES, $name === BlockIds::POWDER_SNOW, $name === BlockIds::CAVE_VINES, $name === BlockIds::CAVE_VINES_BODY_WITH_BERRIES, $name === BlockIds::CAVE_VINES_HEAD_WITH_BERRIES => $found["climbable"] = $dy >= 0 || $found["climbable"],
                $name === BlockIds::WEB => $found["web"] = true,
                $name === BlockIds::ICE, $name === BlockIds::PACKED_ICE, $name === BlockIds::BLUE_ICE, $name === BlockIds::FROSTED_ICE => $found["ice"] = $dy === -1 || $found["ice"],
                $name === BlockIds::SOUL_SAND, $name === BlockIds::SOUL_SOIL => $found["soul"] = $dy === -1 || $found["soul"],
                default => null
            };
        }

        return $found;
    }

    private function standsNear(Vector3 $position) : bool{
        return $this->touchesBlock($position, 0.4, $position->y - 0.6, $position->y + self::COLLISION_MARGIN, true);
    }

    /**
     * @internal
     */
    public function hasGlideSupport(Vector3 $position) : bool{
        return $this->touchesBlock($position, $this->player->getWidth() / 2 - self::COLLISION_MARGIN,
            $position->y - 0.025, $position->y + self::COLLISION_MARGIN, true);
    }

    /**
     * @internal
     */
    public function touchesGlideWall(Vector3 $position, float $x, float $z) : bool{
        return $this->collides($position->add($x, 0.0, $z), true);
    }

    private function collides(Vector3 $position, bool $gliding = false) : bool{
        $player = $this->player;
        $height = $gliding ? Player::GLIDE_HEIGHT : ($player->isSwimming() ? 0.6 : ($player->isSneaking() ? 1.5 : 1.8));

        return $this->touchesBlock($position, $player->getWidth() / 2 - self::COLLISION_MARGIN, $position->y + self::COLLISION_MARGIN, $position->y + $height - self::COLLISION_MARGIN, false);
    }

    private function touchesBlock(Vector3 $position, float $half, float $bottom, float $top, bool $support) : bool{
        $world = $this->player->getWorld();
        $minX = $position->x - $half;
        $maxX = $position->x + $half;
        $minZ = $position->z - $half;
        $maxZ = $position->z + $half;
        $minY = max(Chunk::MIN_Y, (int) floor($bottom) - 1);
        $maxY = min(Chunk::MAX_Y, (int) floor($top));
        $lo = (int) floor($support ? $bottom : $position->y + 0.1);
        $hi = (int) floor($support ? $position->y - 0.05 : $top - 0.1 + self::COLLISION_MARGIN);

        for($x = (int) floor($minX); $x <= (int) floor($maxX); ++$x){
            for($z = (int) floor($minZ); $z <= (int) floor($maxZ); ++$z){
                $chunk = $world->getChunk($x >> 4, $z >> 4);

                if($chunk === null){
                    continue;
                }

                for($y = $minY; $y <= $maxY; ++$y){
                    $block = $chunk->getBlock($x & 15, $y, $z & 15);
                    $boxes = BlockCollision::getBoxes($block);

                    if($boxes !== null){
                        $scale = BlockCollision::BOX_SCALE;

                        foreach($boxes as [$bx, $by, $bz, $ex, $ey, $ez]){
                            if($maxX > $x + $bx / $scale && $minX < $x + $ex / $scale &&
                                $top > $y + $by / $scale && $bottom < $y + $ey / $scale &&
                                $maxZ > $z + $bz / $scale && $minZ < $z + $ez / $scale){
                                return true;
                            }
                        }

                        continue;
                    }

                    if($support && ($y === $lo || $y === $hi) && BlockCollision::isSolid($block)){
                        return true;
                    }

                    // Keep the usual validation margin for the full blocks the client already clips against.
                    if(!$support && $y >= $lo && $y <= $hi && $minX + 0.1 < $x + 1 && $maxX - 0.1 >= $x &&
                        $minZ + 0.1 < $z + 1 && $maxZ - 0.1 >= $z && BlockCollision::isFullCube($block)){
                        return true;
                    }
                }
            }
        }

        return false;
    }
}