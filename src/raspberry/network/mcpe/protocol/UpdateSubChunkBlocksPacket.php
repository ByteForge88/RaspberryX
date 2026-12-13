<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\protocol\types\block\BlockChangeEntry;

use UnexpectedValueException;

use function count;

class UpdateSubChunkBlocksPacket implements Packet{

    public const int MAX_ENTRIES = 4096;

    public int $x;

    public int $y;

    public int $z;

    /**
     * @var list<BlockChangeEntry>
     */
    public array $blocks;

    /**
     * @var list<BlockChangeEntry>
     */
    public array $extras;

    /**
     * @param list<BlockChangeEntry> $blocks
     * @param list<BlockChangeEntry> $extras
     */
    public function __construct(int $x = 0, int $y = 0, int $z = 0, array $blocks = [], array $extras = []){
        $this->x = $x;
        $this->y = $y;
        $this->z = $z;
        $this->blocks = $blocks;
        $this->extras = $extras;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::UPDATE_SUB_CHUNK_BLOCKS_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeVarInt($this->x);
        $writer->writeVarInt($this->y);
        $writer->writeVarInt($this->z);

        foreach([$this->blocks, $this->extras] as $entries){
            $writer->writeUnsignedVarInt(count($entries));

            foreach($entries as $entry){
                $entry->write($writer);
            }
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->x = $reader->readVarInt();
        $this->y = $reader->readVarInt();
        $this->z = $reader->readVarInt();
        $this->blocks = self::readEntries($reader);
        $this->extras = self::readEntries($reader);
    }

    /**
     * @return list<BlockChangeEntry>
     */
    private static function readEntries(BinaryReader $reader) : array{
        $count = $reader->readUnsignedVarInt();

        if($count > self::MAX_ENTRIES){
            throw new UnexpectedValueException("Too many changes in a subchunk block update");
        }

        $entries = [];

        for($i = 0; $i < $count; ++$i){
            $entries[] = BlockChangeEntry::read($reader);
        }

        return $entries;
    }
}