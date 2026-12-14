<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use InvalidArgumentException;
use UnexpectedValueException;

use function abs;
use function is_finite;

final readonly class SpawnExperienceOrbPacket implements Packet{

    private const float MAX_COORDINATE = 3.4028234663852886e38;

    public float $x;

    public float $y;

    public float $z;

    public int $amount;

    public function __construct(float $x = 0.0, float $y = 0.0, float $z = 0.0, int $amount = 1){
        if($amount < 1 || $amount > 0x7fffffff){
            throw new InvalidArgumentException("Experience orb amount must be a positive int32");
        }

        foreach([$x, $y, $z] as $coordinate){
            if(!is_finite($coordinate) || abs($coordinate) > self::MAX_COORDINATE){
                throw new InvalidArgumentException("Invalid experience orb position");
            }
        }

        $this->x = $x;
        $this->y = $y;
        $this->z = $z;
        $this->amount = $amount;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SPAWN_EXPERIENCE_ORB_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeFloat($this->x);
        $writer->writeFloat($this->y);
        $writer->writeFloat($this->z);
        $writer->writeVarInt($this->amount);
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException("SpawnExperienceOrbPacket is server-to-client only");
    }
}