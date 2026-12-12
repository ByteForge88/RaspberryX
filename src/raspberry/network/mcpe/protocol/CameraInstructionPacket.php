<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\math\Vector3;
use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

class CameraInstructionPacket implements Packet{

    public const int LINEAR = 0;
    public const int IN_OUT_SINE = 16;
    public const int IN_OUT_CUBIC = 7;

    public ?int $preset = null;
    public ?bool $clear = null;
    public ?string $splineName = null;
    public ?Vector3 $position = null;
    public ?Vector3 $facing = null;
    public ?float $easeSeconds = null;
    public int $easeType = self::LINEAR;

    /**
     * @var ?array{float, float}
     */
    public ?array $rotation = null;
    /**
     * @var ?array{float, float}
     */
    public ?array $viewOffset = null;
    public ?Vector3 $entityOffset = null;
    public ?bool $default = null;
    public bool $ignoreStartingValues = false;

    public bool $fade = false;
    /**
     * @var ?array{float, float, float}
     */
    public ?array $fadeTimes = null;
    /**
     * @var ?array{float, float, float}
     */
    public ?array $fadeColor = null;

    public static function getPacketId() : int{
        return ProtocolPacketIds::CAMERA_INSTRUCTION_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeBool($this->preset !== null);

        if($this->preset !== null){
            $writer->writeUnsignedInt($this->preset);
            $writer->writeBool($this->easeSeconds !== null);

            if($this->easeSeconds !== null){
                $writer->writeByte($this->easeType);
                $writer->writeFloat($this->easeSeconds);
            }

            self::writeVector($writer, $this->position);
            self::writeFloats($writer, $this->rotation);
            self::writeVector($writer, $this->facing);
            self::writeFloats($writer, $this->viewOffset);
            self::writeVector($writer, $this->entityOffset);
            $writer->writeBool($this->default !== null);

            if($this->default !== null){
                $writer->writeBool($this->default);
            }

            $writer->writeBool($this->ignoreStartingValues);
        }

        $writer->writeBool($this->clear !== null);

        if($this->clear !== null){
            $writer->writeBool($this->clear);
        }

        $writer->writeBool($this->fade);

        if($this->fade){
            self::writeFloats($writer, $this->fadeTimes);
            self::writeFloats($writer, $this->fadeColor);
        }

        $writer->writeBytes("\x00\x00\x00"); // Target, remove target, FOV.
        $writer->writeBool($this->splineName !== null);

        if($this->splineName !== null){
            $writer->writeFloat(0.0);
            $writer->writeBytes("\x00\x00\x00\x00"); // Type and empty curve, progress and rotation vectors.
            $writer->writeString($this->splineName, 256);
            $writer->writeBool(true); // Load a registered spline by name.
        }

        $writer->writeBytes("\x00\x00"); // Attach, detach.
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->preset = $reader->readBool() ? $reader->readUnsignedInt() : null;
        $this->easeSeconds = null;
        $this->easeType = self::LINEAR;
        $this->position = $this->facing = $this->entityOffset = null;
        $this->rotation = $this->viewOffset = null;
        $this->default = null;
        $this->ignoreStartingValues = false;

        if($this->preset !== null){
            if($reader->readBool()){
                $this->easeType = $reader->readByte();
                $this->easeSeconds = $reader->readFloat();
            }

            $this->position = self::readVector($reader);
            $this->rotation = self::readFloats($reader, 2);
            $this->facing = self::readVector($reader);
            $this->viewOffset = self::readFloats($reader, 2);
            $this->entityOffset = self::readVector($reader);
            $this->default = $reader->readBool() ? $reader->readBool() : null;
            $this->ignoreStartingValues = $reader->readBool();
        }

        $this->clear = $reader->readBool() ? $reader->readBool() : null;
        $this->fade = $reader->readBool();
        $this->fadeTimes = $this->fade ? self::readFloats($reader, 3) : null;
        $this->fadeColor = $this->fade ? self::readFloats($reader, 3) : null;

        if($reader->readBytes(3) !== "\x00\x00\x00"){
            throw new UnexpectedValueException("Unsupported camera instruction");
        }

        $this->splineName = null;
        if($reader->readBool()){
            if($reader->readFloat() !== 0.0 || $reader->readBytes(4) !== "\x00\x00\x00\x00"){
                throw new UnexpectedValueException("Expected a named camera spline");
            }

            $this->splineName = $reader->readString(256);
            if(!$reader->readBool()){
                throw new UnexpectedValueException("Expected a registered camera spline");
            }
        }

        if($reader->readBytes(2) !== "\x00\x00"){
            throw new UnexpectedValueException("Unsupported camera attachment instruction");
        }
    }

    private static function writeVector(BinaryWriter $writer, ?Vector3 $value) : void{
        self::writeFloats($writer, $value === null ? null : [$value->x, $value->y, $value->z]);
    }

    private static function readVector(BinaryReader $reader) : ?Vector3{
        $value = self::readFloats($reader, 3);
        return $value === null ? null : new Vector3(...$value);
    }

    /**
     * @param ?list<float> $values
     */
    private static function writeFloats(BinaryWriter $writer, ?array $values) : void{
        $writer->writeBool($values !== null);

        foreach($values ?? [] as $value){
            $writer->writeFloat($value);
        }
    }

    /**
     * @return ?list<float>
     */
    private static function readFloats(BinaryReader $reader, int $count) : ?array{
        if(!$reader->readBool()){
            return null;
        }

        $values = [];

        for($i = 0; $i < $count; ++$i){
            $values[] = $reader->readFloat();
        }

        return $values;
    }
}