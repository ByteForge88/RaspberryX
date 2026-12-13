<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\protocol\types\DataStoreEntry;
use raspberry\network\mcpe\protocol\types\DataStoreOperation;

use LogicException;

class ServerboundDataStorePacket implements Packet{

    public ?DataStoreEntry $update;

    public function __construct(?DataStoreEntry $update = null){
        $this->update = $update;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SERVERBOUND_DATA_STORE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        if($this->update?->operation !== DataStoreOperation::UPDATE){
            throw new LogicException("Serverbound data store packets require an update");
        }

        $this->update->write($writer);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->update = DataStoreEntry::read($reader, DataStoreOperation::UPDATE);
    }
}