<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

use raspberry\math\Vector3;

use raspberry\network\encoding\BinaryWriter;

use raspberry\world\Dimension;

use InvalidArgumentException;

use function abs;
use function is_finite;

final class PrimitiveShape{

    private const int PAYLOAD_BOX = 3;
    private const int PAYLOAD_LINE = 4;

    private const float MAX_FLOAT = 3.4028234663852886e38;

    private static int $nextId = 1;

    public readonly int $id;

    private readonly ?PrimitiveShapeType $type;

    private readonly ?Vector3 $position;

    private readonly ?Vector3 $bounds;

    private readonly ?Dimension $dimension;

    private readonly int $argb;

    private readonly float $seconds;

    private function __construct(
        int $id,
        ?PrimitiveShapeType $type = null,
        ?Vector3 $position = null,
        ?Vector3 $bounds = null,
        ?Dimension $dimension = null,
        int $argb = 0,
        float $seconds = 0.0
    ){
        $this->id = $id;
        $this->type = $type;
        $this->position = $position;
        $this->bounds = $bounds;
        $this->dimension = $dimension;
        $this->argb = $argb;
        $this->seconds = $seconds;

        if($id <= 0){
            throw new InvalidArgumentException("A debug shape ID must be positive");
        }
    }

    public static function create(PrimitiveShapeType $type, Vector3 $position, Vector3 $bounds, Dimension $dimension,
        int $argb, float $seconds, ?int $id = null) : self{
        if(!self::isValidVector($position) || !self::isValidVector($bounds) ||
            !is_finite($seconds) || $seconds < 0.0 || $seconds > self::MAX_FLOAT || $argb < 0 || $argb > 0xffffffff){
            throw new InvalidArgumentException("Invalid debug shape position, bounds, color or duration");
        }

        if($type === PrimitiveShapeType::BOX && ($bounds->x <= 0.0 || $bounds->y <= 0.0 || $bounds->z <= 0.0)){
            throw new InvalidArgumentException("Debug box bounds must be positive on all axes");
        }

        return new self($id ?? self::$nextId++, $type, clone $position, clone $bounds, $dimension, $argb, $seconds);
    }

    public static function remove(int $id) : self{
        return new self($id);
    }

    public function write(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarLong($this->id);
        $type = $this->type;

        if($type === null){
            // A removal omits all nine optional fields and the type-specific payload.
            $writer->writeBytes("\0\0\0\0\0\0\0\0\0\0");
            return;
        }

        $writer->writeBool(true); // Type
        $writer->writeByte($type->value);
        $writer->writeBool(true); // Position
        self::writeVector($writer, $this->position);
        $writer->writeBool(true); // Scale
        $writer->writeFloat(1.0);
        $writer->writeBool(true); // Rotation
        self::writeVector($writer, Vector3::zero());
        $writer->writeBool(true); // Seconds until expiry
        $writer->writeFloat($this->seconds);
        $writer->writeBool(true); // Maximum render distance
        $writer->writeFloat(-1.0);
        $writer->writeBool(true); // Color
        $writer->writeUnsignedInt($this->argb);
        $writer->writeBool(true); // Dimension
        $writer->writeVarInt($this->dimension->value);
        $writer->writeBool(false); // Attached entity
        $writer->writeUnsignedVarInt($type === PrimitiveShapeType::BOX ? self::PAYLOAD_BOX : self::PAYLOAD_LINE);
        self::writeVector($writer, $this->bounds);
    }

    private static function isValidVector(Vector3 $vector) : bool{
        return abs($vector->x) <= self::MAX_FLOAT && abs($vector->y) <= self::MAX_FLOAT && abs($vector->z) <= self::MAX_FLOAT;
    }

    private static function writeVector(BinaryWriter $writer, Vector3 $vector) : void{
        $writer->writeFloat($vector->x);
        $writer->writeFloat($vector->y);
        $writer->writeFloat($vector->z);
    }
}