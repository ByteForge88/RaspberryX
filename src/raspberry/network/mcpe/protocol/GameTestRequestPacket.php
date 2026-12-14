<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use raspberry\network\mcpe\protocol\types\GameTestRotation;

use UnexpectedValueException;

class GameTestRequestPacket implements Packet{

    public const int MAX_NAME_BYTES = 256;

    public int $maxTestsPerBatch;
    public int $repetitions;
    public GameTestRotation $rotation;
    public bool $stopOnFailure;
    public int $x;
    public int $y;
    public int $z;
    public int $testsPerRow;
    public string $name;

    public function __construct(
        string $name = "",
        int $x = 0,
        int $y = 0,
        int $z = 0,
        GameTestRotation $rotation = GameTestRotation::NONE,
        int $repetitions = 1,
        int $maxTestsPerBatch = 0,
        int $testsPerRow = 0,
        bool $stopOnFailure = false
    ){
        $this->name = $name;
        $this->x = $x;
        $this->y = $y;
        $this->z = $z;
        $this->rotation = $rotation;
        $this->repetitions = $repetitions;
        $this->maxTestsPerBatch = $maxTestsPerBatch;
        $this->testsPerRow = $testsPerRow;
        $this->stopOnFailure = $stopOnFailure;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::GAME_TEST_REQUEST_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeVarInt($this->maxTestsPerBatch);
        $writer->writeVarInt($this->repetitions);
        $writer->writeByte($this->rotation->value);
        $writer->writeBool($this->stopOnFailure);
        $writer->writeVarInt($this->x);
        $writer->writeVarInt($this->y);
        $writer->writeVarInt($this->z);
        $writer->writeVarInt($this->testsPerRow);
        $writer->writeString($this->name, self::MAX_NAME_BYTES);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->maxTestsPerBatch = $reader->readVarInt();
        $this->repetitions = $reader->readVarInt();
        $this->rotation = GameTestRotation::tryFrom($reader->readByte()) ?? throw new UnexpectedValueException("Unknown GameTest rotation");
        $this->stopOnFailure = $reader->readBool();
        $this->x = $reader->readVarInt();
        $this->y = $reader->readVarInt();
        $this->z = $reader->readVarInt();
        $this->testsPerRow = $reader->readVarInt();
        $this->name = $reader->readString(self::MAX_NAME_BYTES);
    }
}