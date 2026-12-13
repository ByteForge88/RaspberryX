<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

use raspberry\math\Vector3;

use raspberry\network\encoding\BinaryWriter;

use InvalidArgumentException;

use function abs;
use function array_is_list;
use function count;
use function in_array;
use function is_finite;

final readonly class CameraSpline{

    private const float MAX_FLOAT = 3.4028234663852886e38;

    private const array EASINGS = [
        "linear", "spring", "in_quad", "out_quad", "in_out_quad", "in_cubic", "out_cubic", "in_out_cubic",
        "in_quart", "out_quart", "in_out_quart", "in_quint", "out_quint", "in_out_quint", "in_sine", "out_sine",
        "in_out_sine", "in_expo", "out_expo", "in_out_expo", "in_circ", "out_circ", "in_out_circ", "in_bounce",
        "out_bounce", "in_out_bounce", "in_back", "out_back", "in_out_back", "in_elastic", "out_elastic",
        "in_out_elastic", "inverse_lerp"
    ];

    /**
     * @var list<Vector3>
     */
    private array $points;

    /**
     * @var list<array{float, float, ?string}>
     */
    private array $progressKeyframes;

    /**
     * @var list<array{Vector3, float, ?string}>
     */
    private array $rotationKeyframes;

    public string $name;

    public float $seconds;

    public CameraSplineType $type;

    /**
     * @param list<Vector3> $points
     * @param list<array{float, float, ?string}> $progressKeyframes
     * @param list<array{Vector3, float, ?string}> $rotationKeyframes
     */
    public function __construct(
        string $name,
        float $seconds,
        array $points,
        CameraSplineType $type = CameraSplineType::CATMULL_ROM,
        array $progressKeyframes = [],
        array $rotationKeyframes = []
    ){
        $this->name = $name;
        $this->seconds = $seconds;
        $this->type = $type;

        if(preg_match('/^[a-z0-9_]+:[a-z0-9_.-]+$/D', $name) !== 1 || strlen($name) > 256 ||
            !is_finite($seconds) || $seconds <= 0.0 || $seconds > self::MAX_FLOAT){
            throw new InvalidArgumentException("Invalid camera spline name or duration");
        }

        if(!array_is_list($points) || count($points) < 2){
            throw new InvalidArgumentException("A camera spline needs at least two control points");
        }

        $controlPoints = [];
        foreach($points as $point){
            if(!$point instanceof Vector3){
                throw new InvalidArgumentException("A camera spline control point must be a Vector3");
            }

            self::validateVector($point);
            $controlPoints[] = clone $point;
        }

        $progressKeyframes = $progressKeyframes === [] ? [[0.0, 0.0, null], [1.0, $seconds, null]] : $progressKeyframes;
        $this->points = $controlPoints;
        $this->progressKeyframes = $this->validateFrames($progressKeyframes, false);
        $this->rotationKeyframes = $this->validateFrames($rotationKeyframes, true);
    }

    public function write(BinaryWriter $writer) : void{
        $writer->writeString($this->name, 256);
        $writer->writeFloat($this->seconds);
        $writer->writeString($this->type->value, 32);
        $writer->writeUnsignedVarInt(count($this->points));

        foreach($this->points as $point){
            self::writeVector($writer, $point);
        }

        $writer->writeUnsignedVarInt(count($this->progressKeyframes));
        foreach($this->progressKeyframes as [$progress, $time, $easing]){
            $writer->writeFloat($progress);
            self::writeTimeAndEasing($writer, $time, $easing);
        }

        $writer->writeUnsignedVarInt(count($this->rotationKeyframes));
        foreach($this->rotationKeyframes as [$rotation, $time, $easing]){
            self::writeVector($writer, $rotation);
            self::writeTimeAndEasing($writer, $time, $easing);
        }
    }

    private function validateFrames(array $frames, bool $rotation) : array{
        if(!array_is_list($frames)){
            throw new InvalidArgumentException("Camera spline keyframes must be a list");
        }

        $result = [];
        $previous = 0.0;

        foreach($frames as $frame){
            if(!is_array($frame) || !array_is_list($frame) || count($frame) !== 3){
                throw new InvalidArgumentException("Camera spline keyframes need a value, a time and an optional easing name");
            }

            [$value, $time, $easing] = $frame;
            if((!is_float($time) && !is_int($time)) || !is_finite($time) || $time < $previous || $time > $this->seconds ||
                ($easing !== null && !in_array($easing, self::EASINGS, true))){
                throw new InvalidArgumentException("Invalid camera spline keyframe time or easing");
            }

            if($rotation && $value instanceof Vector3){
                self::validateVector($value);
                $value = clone $value;
            }elseif($rotation || (!is_int($value) && !is_float($value)) || !is_finite($value) || $value < 0.0 || $value > 1.0){
                throw new InvalidArgumentException("A keyframe needs a rotation vector or a progress value from 0 to 1");
            }

            $result[] = [$value, $time, $easing];
            $previous = $time;
        }

        return $result;
    }

    private static function validateVector(Vector3 $vector) : void{
        if(!(abs($vector->x) <= self::MAX_FLOAT && abs($vector->y) <= self::MAX_FLOAT && abs($vector->z) <= self::MAX_FLOAT)){
            throw new InvalidArgumentException("Camera spline coordinates and rotations must fit in finite floats");
        }
    }

    private static function writeVector(BinaryWriter $writer, Vector3 $vector) : void{
        $writer->writeFloat($vector->x);
        $writer->writeFloat($vector->y);
        $writer->writeFloat($vector->z);
    }

    private static function writeTimeAndEasing(BinaryWriter $writer, float $time, ?string $easing) : void{
        $writer->writeFloat($time);
        $writer->writeBool($easing !== null);

        if($easing !== null){
            $writer->writeString($easing, 32);
        }
    }
}