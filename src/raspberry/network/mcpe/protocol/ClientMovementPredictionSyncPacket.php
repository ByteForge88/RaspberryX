<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use InvalidArgumentException;
use UnexpectedValueException;

class ClientMovementPredictionSyncPacket implements Packet{

    public const int ACTOR_FLAG_COUNT = 133;

    private const array ATTRIBUTE_NAMES = [
        "movementSpeed", "underwaterMovementSpeed", "lavaMovementSpeed", "jumpStrength",
        "health", "hunger", "frictionModifier", "bounciness", "airDragModifier"
    ];

    /**
     * @var list<int>
     */
    public array $actorFlags = [];

    public float $boundingBoxScale = 0.0;
    public float $boundingBoxWidth = 0.0;
    public float $boundingBoxHeight = 0.0;

    /**
     * @var array<string, float>
     */
    public array $attributes = [];

    public int $actorUniqueId;
    public bool $flying;

    public function __construct(int $actorUniqueId = 0, bool $flying = false){
        $this->actorUniqueId = $actorUniqueId;
        $this->flying = $flying;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CLIENT_MOVEMENT_PREDICTION_SYNC_PACKET;
    }

    public function hasActorFlag(int $flag) : bool{
        return in_array($flag, $this->actorFlags, true);
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $groups = [0];

        foreach($this->actorFlags as $flag){
            if(!is_int($flag) || $flag < 0 || $flag >= self::ACTOR_FLAG_COUNT){
                throw new InvalidArgumentException("Invalid movement prediction actor flag");
            }

            $index = intdiv($flag, 7);
            $groups[$index] = ($groups[$index] ?? 0) | (1 << ($flag % 7));
        }

        $last = max(array_keys($groups));
        for($i = 0; $i <= $last; ++$i){
            $writer->writeByte(($groups[$i] ?? 0) | ($i < $last ? 0x80 : 0));
        }

        $writer->writeFloat($this->boundingBoxScale);
        $writer->writeFloat($this->boundingBoxWidth);
        $writer->writeFloat($this->boundingBoxHeight);

        foreach(self::ATTRIBUTE_NAMES as $name){
            $writer->writeFloat($this->attributes[$name] ?? 0.0);
        }

        $writer->writeVarLong($this->actorUniqueId);
        $writer->writeBool($this->flying);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->actorFlags = self::readFlags($reader);
        $this->boundingBoxScale = $reader->readFloat();
        $this->boundingBoxWidth = $reader->readFloat();
        $this->boundingBoxHeight = $reader->readFloat();

        $this->attributes = [];
        foreach(self::ATTRIBUTE_NAMES as $name){
            $this->attributes[$name] = $reader->readFloat();
        }

        $this->actorUniqueId = $reader->readVarLong();
        $this->flying = $reader->readBool();
    }

    /**
     * @return list<int>
     */
    private static function readFlags(BinaryReader $reader) : array{
        $flags = [];

        for($offset = 0; $offset < self::ACTOR_FLAG_COUNT; $offset += 7){
            $group = $reader->readByte();

            for($bit = 0; $bit < 7; ++$bit){
                if(($group & (1 << $bit)) !== 0){
                    $flags[] = $offset + $bit;
                }
            }

            if(($group & 0x80) === 0){
                return $flags;
            }
        }

        throw new UnexpectedValueException("Movement prediction actor flags exceed the packet limit");
    }
}