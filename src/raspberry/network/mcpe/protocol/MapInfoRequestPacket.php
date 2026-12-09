<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

class MapInfoRequestPacket implements Packet{

    private const int MAX_PIXELS = 128 * 128;

    public int $mapId;

    public static function getPacketId() : int{
        return ProtocolPacketIds::MAP_INFO_REQUEST_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeVarLong($this->mapId);
        $writer->writeInt(0);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->mapId = $reader->readVarLong();
        $count = $reader->readUnsignedInt();

        if($count > self::MAX_PIXELS){
            throw new UnexpectedValueException("Too many pixels in map info request");
        }

        // The client can describe its cached pixels. The server sends its own saved texture.
        $reader->readBytes($count * 6);
    }
}
