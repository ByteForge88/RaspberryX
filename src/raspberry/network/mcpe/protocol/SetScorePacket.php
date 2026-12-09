<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use raspberry\network\mcpe\protocol\types\scoreboard\ScoreboardEntry;

use UnexpectedValueException;

use function count;

class SetScorePacket implements Packet{

    /** @var list<ScoreboardEntry> */
    public array $entries = [];

    /**
     * @param list<ScoreboardEntry> $entries
     */
    public static function create(array $entries) : self{
        $packet = new self;
        $packet->entries = $entries;
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SET_SCORE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarInt(count($this->entries));

        foreach($this->entries as $entry){
            $entry->write($writer);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $count = $reader->readUnsignedVarInt();

        if($count > $reader->remaining()){
            throw new UnexpectedValueException("Too many scoreboard entries");
        }

        $this->entries = [];

        for($i = 0; $i < $count; ++$i){
            $this->entries[] = ScoreboardEntry::read($reader);
        }
    }
}
