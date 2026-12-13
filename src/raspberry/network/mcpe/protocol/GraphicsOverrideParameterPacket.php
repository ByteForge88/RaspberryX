<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\math\Vector3;
use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\protocol\types\GraphicsOverrideParameterType;

use InvalidArgumentException;
use UnexpectedValueException;

class GraphicsOverrideParameterPacket implements Packet{

    private const int MAX_KEYFRAMES = 255;
    private const int MAX_IDENTIFIER_BYTES = 255;
    private const float MAX_FLOAT = 3.4028234663852886e38;

    /**
     * @var list<array{float, Vector3}>
     */
    public array $keyframes = [];

    public ?float $floatValue = null;
    public ?Vector3 $vectorValue = null;
    public string $biomeIdentifier = "";
    public ?string $playerIdentifier = null;
    public GraphicsOverrideParameterType $parameter = GraphicsOverrideParameterType::SKY_ZENITH_COLOR;
    public bool $reset = false;

    /**
     * @param float|Vector3|list<array{float, Vector3}>|null $value
     */
    public static function create(GraphicsOverrideParameterType $parameter, string $biome, float|Vector3|array|null $value) : self{
        if($biome === "" || strlen($biome) > self::MAX_IDENTIFIER_BYTES){
            throw new InvalidArgumentException("Invalid graphics override biome identifier");
        }

        $packet = new self();
        $packet->parameter = $parameter;
        $packet->biomeIdentifier = $biome;

        if($value === null){
            $packet->reset = true;
        }elseif(is_float($value)){
            $packet->floatValue = self::checkFloat($value);
        }elseif($value instanceof Vector3){
            $packet->vectorValue = self::copyVector($value);
        }else{
            if(!array_is_list($value) || $value === [] || count($value) > self::MAX_KEYFRAMES){
                throw new InvalidArgumentException("Supply a list of 1 to 255 graphics keyframes");
            }

            foreach($value as $frame){
                if(!is_array($frame) || count($frame) !== 2 || !(is_int($frame[0] ?? null) || is_float($frame[0] ?? null)) ||
                    !(($frame[1] ?? null) instanceof Vector3)){
                    throw new InvalidArgumentException("A graphics keyframe needs a time and a vector");
                }

                $packet->keyframes[] = [self::checkFloat($frame[0]), self::copyVector($frame[1])];
            }
        }

        return $packet;
    }

    private static function checkFloat(float $value) : float{
        if(!is_finite($value) || abs($value) > self::MAX_FLOAT){
            throw new InvalidArgumentException("Graphics override values must fit finite 32-bit floats");
        }

        return $value;
    }

    private static function copyVector(Vector3 $value) : Vector3{
        return new Vector3(self::checkFloat($value->x), self::checkFloat($value->y), self::checkFloat($value->z));
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::GRAPHICS_OVERRIDE_PARAMETER_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarInt(count($this->keyframes));

        foreach($this->keyframes as [$time, $value]){
            $writer->writeFloat($time);
            self::writeVector($writer, $value);
        }

        $writer->writeBool($this->floatValue !== null);
        if($this->floatValue !== null){
            $writer->writeFloat($this->floatValue);
        }

        $writer->writeBool($this->vectorValue !== null);
        if($this->vectorValue !== null){
            self::writeVector($writer, $this->vectorValue);
        }

        $writer->writeString($this->biomeIdentifier, self::MAX_IDENTIFIER_BYTES);
        $writer->writeBool($this->playerIdentifier !== null);
        if($this->playerIdentifier !== null){
            $writer->writeString($this->playerIdentifier, self::MAX_IDENTIFIER_BYTES);
        }

        $writer->writeByte($this->parameter->value);
        $writer->writeBool($this->reset);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $count = $reader->readUnsignedVarInt();
        if($count > self::MAX_KEYFRAMES){
            throw new UnexpectedValueException("Too many graphics keyframes");
        }

        $this->keyframes = [];
        for($i = 0; $i < $count; ++$i){
            $this->keyframes[] = [$reader->readFloat(), self::readVector($reader)];
        }

        $this->floatValue = $reader->readBool() ? $reader->readFloat() : null;
        $this->vectorValue = $reader->readBool() ? self::readVector($reader) : null;
        $this->biomeIdentifier = $reader->readString(self::MAX_IDENTIFIER_BYTES);
        $this->playerIdentifier = $reader->readBool() ? $reader->readString(self::MAX_IDENTIFIER_BYTES) : null;
        $this->parameter = GraphicsOverrideParameterType::tryFrom($reader->readByte()) ?? throw new UnexpectedValueException("Unknown graphics override parameter");
        $this->reset = $reader->readBool();
    }

    private static function writeVector(BinaryWriter $writer, Vector3 $value) : void{
        $writer->writeFloat($value->x);
        $writer->writeFloat($value->y);
        $writer->writeFloat($value->z);
    }

    private static function readVector(BinaryReader $reader) : Vector3{
        return new Vector3($reader->readFloat(), $reader->readFloat(), $reader->readFloat());
    }
}