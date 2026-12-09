<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use raspberry\player\AccessControl;

use InvalidArgumentException;
use UnexpectedValueException;

use function preg_match;

class TransferPacket implements Packet{

    public string $address = "";

    public int $port = 19132;

    public static function create(string $address, int $port) : self{
        if($port < 1 || $port > 65535 || (AccessControl::normalizeIp($address) === null &&
            preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.?$/iD', $address) !== 1)){
            throw new InvalidArgumentException("Invalid server transfer destination");
        }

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
        $writer->writeBool(false); //server transfer settings
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException("TransferPacket is only sent by the server");
    }
}
