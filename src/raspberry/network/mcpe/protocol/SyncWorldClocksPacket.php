<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\protocol\types\WorldClock;
use raspberry\network\mcpe\protocol\types\WorldClockMarker;
use raspberry\network\mcpe\protocol\types\WorldClockOperation;
use raspberry\network\mcpe\protocol\types\WorldClockState;

use InvalidArgumentException;
use UnexpectedValueException;

use function array_values;
use function count;
use function is_int;

class SyncWorldClocksPacket implements Packet{

    private const int MAX_ENTRIES = 256;

    private WorldClockOperation $operation;
    private int $clockId;

    /**
     * @var list<WorldClockState|WorldClock|WorldClockMarker|int>
     */
    private array $entries;

    /**
     * @param array<WorldClockState|WorldClock|WorldClockMarker|int> $entries
     */
    public function __construct(WorldClockOperation $operation = WorldClockOperation::SYNC_STATE, array $entries = [], int $clockId = 0){
        if(count($entries) > self::MAX_ENTRIES){
            throw new InvalidArgumentException("Too many world clock entries");
        }

        foreach($entries as $entry){
            $valid = match($operation){
                WorldClockOperation::SYNC_STATE => $entry instanceof WorldClockState,
                WorldClockOperation::INITIALIZE_REGISTRY => $entry instanceof WorldClock,
                WorldClockOperation::ADD_MARKERS => $entry instanceof WorldClockMarker,
                WorldClockOperation::REMOVE_MARKERS => is_int($entry)
            };

            if(!$valid){
                throw new InvalidArgumentException("World clock entry does not match its operation");
            }
        }

        $this->operation = $operation;
        $this->clockId = $clockId;
        $this->entries = array_values($entries);
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SYNC_WORLD_CLOCKS_PACKET;
    }

    public function getOperation() : WorldClockOperation{
        return $this->operation;
    }

    public function getClockId() : int{
        return $this->clockId;
    }

    /**
     * @return list<WorldClockState|WorldClock|WorldClockMarker|int>
     */
    public function getEntries() : array{
        return $this->entries;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarInt($this->operation->value);

        if($this->operation === WorldClockOperation::ADD_MARKERS || $this->operation === WorldClockOperation::REMOVE_MARKERS){
            $writer->writeUnsignedVarLong($this->clockId);
        }

        $writer->writeUnsignedVarInt(count($this->entries));

        foreach($this->entries as $entry){
            if(is_int($entry)){
                $writer->writeUnsignedVarLong($entry);
            }else{
                $entry->write($writer);
            }
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->operation = WorldClockOperation::tryFrom($reader->readUnsignedVarInt()) ?? throw new UnexpectedValueException("Unknown world clock operation");
        $this->clockId = match($this->operation){
            WorldClockOperation::ADD_MARKERS, WorldClockOperation::REMOVE_MARKERS => $reader->readUnsignedVarLong(),
            default => 0
        };

        $count = $reader->readUnsignedVarInt();

        if($count > self::MAX_ENTRIES){
            throw new UnexpectedValueException("Too many world clock entries");
        }

        $this->entries = [];

        for($i = 0; $i < $count; ++$i){
            $this->entries[] = match($this->operation){
                WorldClockOperation::SYNC_STATE => WorldClockState::read($reader),
                WorldClockOperation::INITIALIZE_REGISTRY => WorldClock::read($reader),
                WorldClockOperation::ADD_MARKERS => WorldClockMarker::read($reader),
                WorldClockOperation::REMOVE_MARKERS => $reader->readUnsignedVarLong()
            };
        }
    }
}