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

    public string $name;

    public string $parent;

    public ?float $x;

    public ?float $y;

    public ?float $z;

    public ?float $pitch;

    public ?float $yaw;

    public ?float $rotationSpeed;

    public ?bool $snapToTarget;

    /**
     * @var ?array{float, float}
     */
    public ?array $horizontalRotationLimit;

    /**
     * @var ?array{float, float}
     */
    public ?array $verticalRotationLimit;

    public ?bool $continueTargeting;

    public ?float $blockListeningRadius;

    /**
     * @var ?array{float, float}
     */
    public ?array $viewOffset;

    /**
     * @var ?array{float, float, float}
     */
    public ?array $entityOffset;

    public ?float $radius;

    public ?float $yawLimitMin;

    public ?float $yawLimitMax;

    public ?int $listener;

    public ?bool $playerEffects;

    public ?int $controlScheme;

    public bool $inheritStartingRotation;

    /**
     * @var ?array{float, float}
     */
    public ?array $startingRotation;

    public ?CameraAimAssist $aimAssist;

    /**
     * @param ?array{float, float} $horizontalRotationLimit
     * @param ?array{float, float} $verticalRotationLimit
     * @param ?array{float, float} $viewOffset
     * @param ?array{float, float, float} $entityOffset
     * @param ?array{float, float} $startingRotation
     */
    public function __construct(
        string $name,
        string $parent = "",
        ?float $x = null,
        ?float $y = null,
        ?float $z = null,
        ?float $pitch = null,
        ?float $yaw = null,
        ?float $rotationSpeed = null,
        ?bool $snapToTarget = null,
        ?array $horizontalRotationLimit = null,
        ?array $verticalRotationLimit = null,
        ?bool $continueTargeting = null,
        ?float $blockListeningRadius = null,
        ?array $viewOffset = null,
        ?array $entityOffset = null,
        ?float $radius = null,
        ?float $yawLimitMin = null,
        ?float $yawLimitMax = null,
        ?int $listener = null,
        ?bool $playerEffects = null,
        ?int $controlScheme = null,
        bool $inheritStartingRotation = true,
        ?array $startingRotation = null,
        ?CameraAimAssist $aimAssist = null
    ){
        $this->name = $name;
        $this->parent = $parent;
        $this->x = $x;
        $this->y = $y;
        $this->z = $z;
        $this->pitch = $pitch;
        $this->yaw = $yaw;
        $this->rotationSpeed = $rotationSpeed;
        $this->snapToTarget = $snapToTarget;
        $this->horizontalRotationLimit = $horizontalRotationLimit;
        $this->verticalRotationLimit = $verticalRotationLimit;
        $this->continueTargeting = $continueTargeting;
        $this->blockListeningRadius = $blockListeningRadius;
        $this->viewOffset = $viewOffset;
        $this->entityOffset = $entityOffset;
        $this->radius = $radius;
        $this->yawLimitMin = $yawLimitMin;
        $this->yawLimitMax = $yawLimitMax;
        $this->listener = $listener;
        $this->playerEffects = $playerEffects;
        $this->controlScheme = $controlScheme;
        $this->inheritStartingRotation = $inheritStartingRotation;
        $this->startingRotation = $startingRotation;
        $this->aimAssist = $aimAssist;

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