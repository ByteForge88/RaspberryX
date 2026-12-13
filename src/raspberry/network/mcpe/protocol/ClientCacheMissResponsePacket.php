<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

use function count;

final readonly class ClientCacheMissResponsePacket implements Packet{

    /**
     * @var array<int, string>
     */
    public array $blobs;

    /**
     * @param array<int, string> $blobs Blob data indexed by its 64-bit hash
     */
    public function __construct(array $blobs = []){
        $this->blobs = $blobs;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CLIENT_CACHE_MISS_RESPONSE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarInt(count($this->blobs));

        foreach($this->blobs as $hash => $data){
            $writer->writeLong($hash);
            $writer->writeString($data, PacketBatch::MAX_PACKET_BYTES);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException("ClientCacheMissResponsePacket is server-to-client only");
    }
}