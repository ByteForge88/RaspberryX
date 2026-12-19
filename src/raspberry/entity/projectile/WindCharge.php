<?php

declare(strict_types=1);

namespace raspberry\entity\projectile;

use raspberry\block\Bells;
use raspberry\block\BlockControls;
use raspberry\block\BlockIds;
use raspberry\block\BlockProperties;
use raspberry\block\BlockState;

use raspberry\entity\EntityIds;
use raspberry\entity\Living;
use raspberry\entity\damage\DamageSource;

use raspberry\math\Facing;
use raspberry\math\Vector3;

use raspberry\network\mcpe\protocol\types\EntityMetadata;

use raspberry\player\Player;

use raspberry\world\Explosion;
use raspberry\world\GameRules;

use function abs;
use function floor;
use function max;
use function min;

class WindCharge extends Throwable{

    public const float PLAYER_VELOCITY = 2.25;
    public const float DISPENSER_VELOCITY = 1.5;
    public const float BURST_POWER = 1.2;
    public const float BURST_KNOCKBACK = 1.22;

    private const int DEFLECT_IMMUNITY_TICKS = 10;
    private const float DEFLECT_SPEED = 1.0;
    private const float BURST_OFFSET = 0.25;
    private const float PVP_DISABLED_BURST_OFFSET = 0.85;

    public function getNetworkTypeId() : string{
        return EntityIds::WIND_CHARGE_PROJECTILE;
    }

    public function getWidth() : float{
        return 0.3125;
    }

    public function getHeight() : float{
        return 0.3125;
    }

    public function createMetadata() : EntityMetadata{
        $metadata = parent::createMetadata();
        $metadata->setFlag(EntityMetadata::FLAG_CRITICAL, $this->owner instanceof Player);
        $metadata->setLong(EntityMetadata::KEY_OWNER, $this->getOwner()?->getId() ?? -1);
        return $metadata;
    }

    public function deflect(Player $player) : bool{
        if($this->closed || $this->age < self::DEFLECT_IMMUNITY_TICKS || $player->isDead() ||
            !$player->getGameMode()->allowsInteraction() || $player->getWorld() !== $this->world){
            return false;
        }

        $this->redirectFrom($player, self::DEFLECT_SPEED);
        return true;
    }

    protected function getGravity() : float{
        return 0.0;
    }

    protected function getDrag() : float{
        return 1.0;
    }

    protected function getHitMargin() : float{
        return 0.0;
    }

    protected function onHitEntity(Living $target, Vector3 $point) : void{
        $owner = $this->getOwner();

        if($target instanceof Player && $owner instanceof Player && $target !== $owner &&
            (!$this->world->getGameRules()->getBool(GameRules::PVP) || !$owner->getNetworkSession()->getServer()->isPvpEnabled())){
            $length = $this->motion->length();

            if($length > 0.0){
                $offset = self::PVP_DISABLED_BURST_OFFSET / $length;
                $point = $point->add($this->motion->x * $offset, $this->motion->y * $offset, $this->motion->z * $offset);
            }

            $this->burst($point);
            return;
        }

        if($target->damage(new DamageSource(DamageSource::CAUSE_PROJECTILE, 1.0, $owner ?? $this))){
            $target->knockBack($this->motion->x, $this->motion->z);
        }

        $this->burst($point);
    }

    protected function getBlockImpact(BlockState $block, int $x, int $y, int $z, Vector3 $point) : ?Vector3{
        return $this->getShapedBlockImpact($block, $x, $y, $z, $point, self::BURST_OFFSET);
    }

    protected function onHitBlock(int $x, int $y, int $z, Vector3 $point) : void{
        $this->burst($point);
    }

    private function burst(Vector3 $point) : void{
        $explosion = new Explosion($this->world, $point, self::BURST_POWER, $this);
        $explosion->setBlockBreaking(false);
        $explosion->explode();
        $this->close();
    }

    /**
     * @internal
     */
    public function activateBlocks(Vector3 $center) : void{
        $world = $this->world;
        $radius = self::BURST_POWER * 2;
        $radiusSquared = $radius * $radius;
        $minY = max($world->getMinY(), (int) floor($center->y - $radius));
        $maxY = min($world->getMaxY(), (int) floor($center->y + $radius));
        $doors = [];

        for($x = (int) floor($center->x - $radius); $x <= (int) floor($center->x + $radius); ++$x){
            for($z = (int) floor($center->z - $radius); $z <= (int) floor($center->z + $radius); ++$z){
                if(!$world->isChunkLoaded($x >> 4, $z >> 4)){
                    continue;
                }

                for($y = $minY; $y <= $maxY; ++$y){
                    $dx = $x + 0.5 - $center->x;
                    $dy = $y + 0.5 - $center->y;
                    $dz = $z + 0.5 - $center->z;

                    if($dx * $dx + $dy * $dy + $dz * $dz > $radiusSquared){
                        continue;
                    }

                    $block = $world->getBlock($x, $y, $z);

                    if($block->hasProperty(BlockProperties::DOOR_HINGE_BIT)){
                        $lowerY = $y - ($block->getProperty(BlockProperties::UPPER_BLOCK_BIT) === true ? 1 : 0);
                        $key = "$x:$lowerY:$z";

                        if(isset($doors[$key])){
                            continue;
                        }

                        $doors[$key] = true;
                    }

                    if($block->getName() === BlockIds::BELL){
                        $face = abs($dx) > abs($dz) ? ($dx > 0 ? Facing::WEST : Facing::EAST) : ($dz > 0 ? Facing::NORTH : Facing::SOUTH);
                        Bells::ring($world, $x, $y, $z, $face);
                    }else{
                        BlockControls::activate($world, $x, $y, $z, $block);
                    }
                }
            }
        }
    }
}