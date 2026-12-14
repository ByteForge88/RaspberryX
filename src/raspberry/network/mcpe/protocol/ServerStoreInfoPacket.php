<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use InvalidArgumentException;

use function strlen;

class ServerStoreInfoPacket implements Packet{

    private const int MAX_CONFIG_TEXT_BYTES = 1048576;

    public ?string $storeId;

    public string $storeName;

    public function __construct(?string $storeId = null, string $storeName = ""){
        if($storeId !== null && strlen($storeId) + strlen($storeName) > self::MAX_CONFIG_TEXT_BYTES){
            throw new InvalidArgumentException("Store configuration is too long");
        }

        $this->storeId = $storeId;
        $this->storeName = $storeName;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SERVER_STORE_INFO_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeBool($this->storeId !== null);

        if($this->storeId !== null){
            $writer->writeString($this->storeId);
            $writer->writeString($this->storeName);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $present = $reader->readBool();
        $this->storeId = $present ? $reader->readString() : null;
        $this->storeName = $present ? $reader->readString() : "";
    }
}