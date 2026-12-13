<?php

declare(strict_types=1);

namespace raspberry\world;

use raspberry\math\Facing;
use raspberry\math\Vector3;

use InvalidArgumentException;
use LogicException;

use function in_array;

class Position extends Vector3{

    private readonly World $world;

    public function __construct(float $x, float $y, float $z, World $world){
        $this->world = $world;

        parent::__construct($x, $y, $z);
    }

    public static function fromVector(Vector3 $position, World $world) : self{
        return new self($position->x, $position->y, $position->z, $world);
    }

    public function asVector3() : Vector3{
        return new Vector3($this->x, $this->y, $this->z);
    }

    public function isValid() : bool{
        return !$this->world->isClosed();
    }

    public function getWorld() : World{
        if(!$this->isValid()){
            throw new LogicException("This position belongs to a closed world");
        }

        return $this->world;
    }

    public function add(float $x, float $y, float $z) : self{
        return new self($this->x + $x, $this->y + $y, $this->z + $z, $this->world);
    }

    public function getSide(int $face, int $step = 1) : self{
        if(!in_array($face, Facing::ALL, true)){
            throw new InvalidArgumentException("Unknown face {$face}");
        }

        [$x, $y, $z] = Facing::offset($face);
        return $this->add($x * $step, $y * $step, $z * $step);
    }

    public function equals(Vector3 $other) : bool{
        return parent::equals($other) && (!($other instanceof self) || $this->world === $other->world);
    }

    public function __toString() : string{
        $world = $this->world->getName();
        $dimension = $this->world->getDimension()->getName();
        return "{$world}[{$dimension}] " . parent::__toString();
    }
}