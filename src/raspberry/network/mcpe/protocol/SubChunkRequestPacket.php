<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

use function count;

class SubChunkRequestPacket implements Packet{

    public const int MAX_OFFSETS = 8192;

    public int $dimension;
    public int $x;
    public int $y;
    public int $z;

    /**
     * @var list<array{int, int, int}>
     */
    public array $offsets;

    /**
     * @param list<array{int, int, int}> $offsets
     */
    public function __construct(int $dimension = 0, int $x = 0, int $y = 0, int $z = 0, array $offsets = []){
        $this->dimension = $dimension;
        $this->x = $x;
        $this->y = $y;
        $this->z = $z;
        $this->offsets = $offsets;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SUB_CHUNK_REQUEST_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeVarInt($this->dimension);
        $writer->writeUnsignedVarInt(count($this->offsets));

        foreach($this->offsets as [$dx, $dy, $dz]){
            $writer->writeByte($dx & 0xff);
            $writer->writeByte($dy & 0xff);
            $writer->writeByte($dz & 0xff);
        }

        $writer->writeInt($this->x);
        $writer->writeInt($this->y);
        $writer->writeInt($this->z);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->dimension = $reader->readVarInt();
        $count = $reader->readUnsignedVarInt();

        if($count > self::MAX_OFFSETS || $count * 3 + 12 > $reader->remaining()){
            throw new UnexpectedValueException("Invalid subchunk request offset count");
        }

        $this->offsets = [];

        for($i = 0; $i < $count; ++$i){
            $this->offsets[] = [self::readOffset($reader), self::readOffset($reader), self::readOffset($reader)];
        }

        $this->x = $reader->readInt();
        $this->y = $reader->readInt();
        $this->z = $reader->readInt();
    }

    private static function readOffset(BinaryReader $reader) : int{
        $byte = $reader->readByte();
        return $byte >= 128 ? $byte - 256 : $byte;
    }
}