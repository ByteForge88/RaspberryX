<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

class TransferPacket implements Packet{

    public string $address = "";

    public int $port = 19132;

    public static function create(string $address, int $port) : self{
        $packet = new self();
        $packet->address = $address;
        $packet->port = $port;
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::TRANSFER_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeString($this->address);
        $writer->writeUnsignedShort($this->port);
        $writer->writeBool(false); //reload world
        $writer->writeBool(false); //gathering configuration
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException("TransferPacket is only sent by the server");
    }
}
