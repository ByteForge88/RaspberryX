<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

use function count;

class ClientCacheBlobStatusPacket implements Packet{

    public const int MAX_HASHES = 4095;

    /**
     * @var list<int>
     */
    public array $misses;

    /**
     * @var list<int>
     */
    public array $hits;

    /**
     * @param list<int> $misses
     * @param list<int> $hits
     */
    public function __construct(array $misses = [], array $hits = []){
        $this->misses = $misses;
        $this->hits = $hits;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CLIENT_CACHE_BLOB_STATUS_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        foreach([$this->misses, $this->hits] as $hashes){
            $writer->writeUnsignedVarInt(count($hashes));

            foreach($hashes as $hash){
                $writer->writeLong($hash);
            }
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->misses = self::readHashes($reader);
        $this->hits = self::readHashes($reader);
    }

    /**
     * @return list<int>
     */
    private static function readHashes(BinaryReader $reader) : array{
        $count = $reader->readUnsignedVarInt();

        if($count > self::MAX_HASHES || $count * 8 > $reader->remaining()){
            throw new UnexpectedValueException("Invalid client cache hash count");
        }

        $hashes = [];

        for($i = 0; $i < $count; ++$i){
            $hashes[] = $reader->readLong();
        }

        return $hashes;
    }
}