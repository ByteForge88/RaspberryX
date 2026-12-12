<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use InvalidArgumentException;

final readonly class CameraPreset{

    public const string FIRST_PERSON = "minecraft:first_person";
    public const string FIXED_BOOM = "minecraft:fixed_boom";
    public const string FOLLOW_ORBIT = "minecraft:follow_orbit";
    public const string FREE = "minecraft:free";
    public const string THIRD_PERSON = "minecraft:third_person";
    public const string THIRD_PERSON_FRONT = "minecraft:third_person_front";

    // The order of the optional fields is part of the packet format.
    private const array OPTIONS = [
        "x" => "Float", "y" => "Float", "z" => "Float",
        "pitch" => "Float", "yaw" => "Float", "rotationSpeed" => "Float", "snapToTarget" => "Bool",
        "horizontalRotationLimit" => 2, "verticalRotationLimit" => 2,
        "continueTargeting" => "Bool", "blockListeningRadius" => "Float",
        "viewOffset" => 2, "entityOffset" => 3, "radius" => "Float",
        "yawLimitMin" => "Float", "yawLimitMax" => "Float", "listener" => "Byte", "playerEffects" => "Bool"
    ];

    /**
     * @param ?array{float, float} $horizontalRotationLimit
     * @param ?array{float, float} $verticalRotationLimit
     * @param ?array{float, float} $viewOffset
     * @param ?array{float, float, float} $entityOffset
     * @param ?array{float, float} $startingRotation
     */
    public function __construct(
        public string $name,
        public string $parent = "",
        public ?float $x = null,
        public ?float $y = null,
        public ?float $z = null,
        public ?float $pitch = null,
        public ?float $yaw = null,
        public ?float $rotationSpeed = null,
        public ?bool $snapToTarget = null,
        public ?array $horizontalRotationLimit = null,
        public ?array $verticalRotationLimit = null,
        public ?bool $continueTargeting = null,
        public ?float $blockListeningRadius = null,
        public ?array $viewOffset = null,
        public ?array $entityOffset = null,
        public ?float $radius = null,
        public ?float $yawLimitMin = null,
        public ?float $yawLimitMax = null,
        public ?int $listener = null,
        public ?bool $playerEffects = null,
        public ?int $controlScheme = null,
        public bool $inheritStartingRotation = true,
        public ?array $startingRotation = null,
        public ?CameraAimAssist $aimAssist = null
    ){
        foreach(self::OPTIONS as $name => $type){
            $value = $this->{$name};

            if($value === null){
                continue;
            }

            if(is_int($type)){
                self::validateVector($value, $type);
            }elseif($type === "Float" && !is_finite($value)){
                throw new InvalidArgumentException("Camera preset {$name} must be finite");
            }
        }

        if($this->startingRotation !== null){
            self::validateVector($this->startingRotation, 2);
        }

        if(($this->listener !== null && ($this->listener < 0 || $this->listener > 1)) ||
            ($this->controlScheme !== null && ($this->controlScheme < 0 || $this->controlScheme > 4))){
            throw new InvalidArgumentException("Invalid camera preset listener or control scheme");
        }
    }

    private static function validateVector(array $values, int $size) : void{
        if(!array_is_list($values) || count($values) !== $size){
            throw new InvalidArgumentException("Camera preset vector must have {$size} components");
        }

        foreach($values as $value){
            if((!is_int($value) && !is_float($value)) || !is_finite($value)){
                throw new InvalidArgumentException("Camera preset vector components must be finite numbers");
            }
        }
    }


    /**
     * @return array<string, self>
     */
    public static function defaults() : array{
        return [
            self::FIRST_PERSON => new self(self::FIRST_PERSON),
            self::FIXED_BOOM => new self(self::FIXED_BOOM, viewOffset: [0.0, 0.0], entityOffset: [0.0, 0.0, 0.0]),
            self::FOLLOW_ORBIT => new self(self::FOLLOW_ORBIT, viewOffset: [0.0, 0.0], entityOffset: [0.0, 0.0, 0.0], radius: 10.0),
            self::FREE => new self(self::FREE, x: 0.0, y: 0.0, z: 0.0, pitch: 0.0, yaw: 0.0),
            self::THIRD_PERSON => new self(self::THIRD_PERSON),
            self::THIRD_PERSON_FRONT => new self(self::THIRD_PERSON_FRONT)
        ];
    }

    public function write(BinaryWriter $writer) : void{
        $writer->writeString($this->name);
        $writer->writeString($this->parent);

        foreach(self::OPTIONS as $name => $type){
            $value = $this->{$name};
            $writer->writeBool($value !== null);

            if($value === null){
                continue;
            }

            if(is_int($type)){
                for($i = 0; $i < $type; ++$i){
                    $writer->writeFloat($value[$i]);
                }
            }else{
                $writer->{"write" . $type}($value);
            }
        }

        $writer->writeBool($this->aimAssist !== null);
        $this->aimAssist?->write($writer);

        $writer->writeBool($this->controlScheme !== null);

        if($this->controlScheme !== null){
            $writer->writeByte($this->controlScheme);
        }

        $writer->writeBool($this->inheritStartingRotation);
        $writer->writeBool($this->startingRotation !== null);

        if($this->startingRotation !== null){
            $writer->writeFloat($this->startingRotation[0]);
            $writer->writeFloat($this->startingRotation[1]);
        }
    }

    public static function read(BinaryReader $reader) : self{
        $fields = ["name" => $reader->readString(), "parent" => $reader->readString()];

        foreach(self::OPTIONS as $name => $type){
            if(!$reader->readBool()){
                continue;
            }

            if(is_int($type)){
                $value = [];

                for($i = 0; $i < $type; ++$i){
                    $value[] = $reader->readFloat();
                }

                $fields[$name] = $value;
            }else{
                $fields[$name] = $reader->{"read" . $type}();
            }
        }

        $fields["aimAssist"] = $reader->readBool() ? CameraAimAssist::read($reader) : null;

        $fields["controlScheme"] = $reader->readBool() ? $reader->readByte() : null;
        $fields["inheritStartingRotation"] = $reader->readBool();
        $fields["startingRotation"] = $reader->readBool() ? [$reader->readFloat(), $reader->readFloat()] : null;
        return new self(...$fields);
    }
}