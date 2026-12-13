<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\protocol\types\DataStoreEntry;
use raspberry\network\mcpe\protocol\types\DataStoreOperation;

use InvalidArgumentException;
use UnexpectedValueException;

use function count;

class ClientboundDataStorePacket implements Packet{

    public const int MAX_ENTRIES = 500;

    /**
     * @var list<DataStoreEntry>
     */
    private array $entries;

    /**
     * @param list<DataStoreEntry> $entries
     */
    public function __construct(array $entries = []){
        if(count($entries) > self::MAX_ENTRIES){
            throw new InvalidArgumentException("Too many data store entries");
        }

        $this->entries = $entries;
    }

    /**
     * @return list<DataStoreEntry>
     */
    public function getEntries() : array{
        return $this->entries;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CLIENTBOUND_DATA_STORE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarInt(count($this->entries));

        foreach($this->entries as $entry){
            $writer->writeUnsignedVarInt($entry->operation->value);
            $entry->write($writer);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $count = $reader->readUnsignedVarInt();

        if($count > self::MAX_ENTRIES){
            throw new UnexpectedValueException("Too many data store entries");
        }

        $this->entries = [];

        for($i = 0; $i < $count; ++$i){
            $operation = DataStoreOperation::tryFrom($reader->readUnsignedVarInt()) ?? throw new UnexpectedValueException("Unknown data store operation");
            $this->entries[] = DataStoreEntry::read($reader, $operation);
        }
    }
}