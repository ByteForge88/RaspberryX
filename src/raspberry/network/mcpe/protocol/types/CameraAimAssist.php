<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use InvalidArgumentException;
use UnexpectedValueException;

use function is_finite;
use function strlen;

final readonly class CameraAimAssist{

    public const float DEFAULT_X_ANGLE = 30.0;
    public const float DEFAULT_Y_ANGLE = 45.0;
    public const float DEFAULT_DISTANCE = 5.7;

    public ?string $presetId;

    public ?CameraAimAssistTargetMode $targetMode;

    public ?float $xAngle;

    public ?float $yAngle;

    public ?float $distance;

    public function __construct(
        ?string $presetId = null,
        ?CameraAimAssistTargetMode $targetMode = null,
        ?float $xAngle = null,
        ?float $yAngle = null,
        ?float $distance = null
    ){
        $this->presetId = $presetId;
        $this->targetMode = $targetMode;
        $this->xAngle = $xAngle;
        $this->yAngle = $yAngle;
        $this->distance = $distance;

        if($presetId !== null && strlen($presetId) > 256){
            throw new InvalidArgumentException("Camera aim-assist preset ID is too long");
        }

        if(($xAngle === null) !== ($yAngle === null) ||
            ($xAngle !== null && (!is_finite($xAngle) || $xAngle < 10.0 || $xAngle > 90.0 ||
                !is_finite($yAngle) || $yAngle < 10.0 || $yAngle > 90.0))){
            throw new InvalidArgumentException("Supply both camera aim-assist angles in the range 10 to 90 degrees");
        }

        if($distance !== null && (!is_finite($distance) || $distance < 1.0 || $distance > 16.0)){
            throw new InvalidArgumentException("Camera aim-assist distance must be between 1 and 16 blocks");
        }
    }

    public function write(BinaryWriter $writer) : void{
        $writer->writeBool($this->presetId !== null);
        if($this->presetId !== null){
            $writer->writeString($this->presetId, 256);
        }

        $writer->writeBool($this->targetMode !== null);
        if($this->targetMode !== null){
            $writer->writeByte($this->targetMode->value);
        }

        $writer->writeBool($this->xAngle !== null);
        if($this->xAngle !== null){
            $writer->writeFloat($this->xAngle);
            $writer->writeFloat($this->yAngle);
        }

        $writer->writeBool($this->distance !== null);
        if($this->distance !== null){
            $writer->writeFloat($this->distance);
        }
    }

    public static function read(BinaryReader $reader) : self{
        $preset = $reader->readBool() ? $reader->readString(256) : null;
        $targetMode = $reader->readBool() ?
            CameraAimAssistTargetMode::tryFrom($reader->readByte()) ?? throw new UnexpectedValueException("Invalid camera preset aim-assist target mode") : null;
        $hasAngles = $reader->readBool();
        $xAngle = $hasAngles ? $reader->readFloat() : null;
        $yAngle = $hasAngles ? $reader->readFloat() : null;
        $distance = $reader->readBool() ? $reader->readFloat() : null;
        return new self($preset, $targetMode, $xAngle, $yAngle, $distance);
    }
}