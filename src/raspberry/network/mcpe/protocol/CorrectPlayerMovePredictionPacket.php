<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\math\Vector3;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use raspberry\network\mcpe\protocol\types\MovementPredictionType;

use InvalidArgumentException;
use UnexpectedValueException;

use function abs;
use function is_finite;

class CorrectPlayerMovePredictionPacket implements Packet{

    private const float MAX_FLOAT = 3.4028234663852886e38;

    public Vector3 $position;

    public Vector3 $velocity;

    public bool $onGround;

    public int $tick;

    public MovementPredictionType $type;

    public float $vehiclePitch;

    public float $vehicleYaw;

    public ?float $vehicleAngularVelocity;

    public function __construct(
        ?Vector3 $position = null,
        ?Vector3 $velocity = null,
        bool $onGround = false,
        int $tick = 0,
        MovementPredictionType $type = MovementPredictionType::PLAYER,
        float $vehiclePitch = 0.0,
        float $vehicleYaw = 0.0,
        ?float $vehicleAngularVelocity = null
    ){
        $this->position = $position ?? Vector3::zero();
        $this->velocity = $velocity ?? Vector3::zero();
        $this->onGround = $onGround;
        $this->tick = $tick;
        $this->type = $type;
        $this->vehiclePitch = $vehiclePitch;
        $this->vehicleYaw = $vehicleYaw;
        $this->vehicleAngularVelocity = $vehicleAngularVelocity;

        foreach([$this->position->x, $this->position->y, $this->position->z, $this->velocity->x, $this->velocity->y,
            $this->velocity->z, $vehiclePitch, $vehicleYaw, $vehicleAngularVelocity ?? 0.0] as $value){
            if(!is_finite($value) || abs($value) > self::MAX_FLOAT){
                throw new InvalidArgumentException("Movement correction values must fit in a finite float32");
            }
        }
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CORRECT_PLAYER_MOVE_PREDICTION_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeByte($this->type->value);

        foreach([$this->position, $this->velocity] as $vector){
            $writer->writeFloat($vector->x);
            $writer->writeFloat($vector->y);
            $writer->writeFloat($vector->z);
        }

        $writer->writeFloat($this->vehiclePitch);
        $writer->writeFloat($this->vehicleYaw);
        $writer->writeBool($this->vehicleAngularVelocity !== null);

        if($this->vehicleAngularVelocity !== null){
            $writer->writeFloat($this->vehicleAngularVelocity);
        }

        $writer->writeBool($this->onGround);
        $writer->writeUnsignedVarLong($this->tick);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->type = MovementPredictionType::tryFrom($reader->readByte()) ?? throw new UnexpectedValueException("Invalid movement prediction type");
        $this->position = new Vector3($reader->readFloat(), $reader->readFloat(), $reader->readFloat());
        $this->velocity = new Vector3($reader->readFloat(), $reader->readFloat(), $reader->readFloat());
        $this->vehiclePitch = $reader->readFloat();
        $this->vehicleYaw = $reader->readFloat();
        $this->vehicleAngularVelocity = $reader->readBool() ? $reader->readFloat() : null;
        $this->onGround = $reader->readBool();
        $this->tick = $reader->readUnsignedVarLong();
    }
}