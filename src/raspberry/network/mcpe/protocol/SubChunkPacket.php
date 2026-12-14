<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use raspberry\network\mcpe\protocol\types\SubChunkEntry;

use UnexpectedValueException;

use function count;

final readonly class SubChunkPacket implements Packet{

    public int $dimension;
    public int $x;
    public int $y;
    public int $z;

    /**
     * @var list<SubChunkEntry>
     */
    public array $entries;

    public function __construct(int $dimension = 0, int $x = 0, int $y = 0, int $z = 0, SubChunkEntry ...$entries){
        $this->dimension = $dimension;
        $this->x = $x;
        $this->y = $y;
        $this->z = $z;
        $this->entries = $entries;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SUB_CHUNK_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeBool(false); // full payloads instead of cached blobs
        $writer->writeVarInt($this->dimension);
        $writer->writeInt($this->x);
        $writer->writeInt($this->y);
        $writer->writeInt($this->z);
        $writer->writeUnsignedVarInt(count($this->entries));

        foreach($this->entries as $entry){
            $entry->write($writer);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException("SubChunkPacket is server-to-client only");
    }
}