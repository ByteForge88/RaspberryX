<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class CurrentStructureFeaturePacket implements Packet{

    public string $featureId;

    public function __construct(string $featureId = ""){
        $this->featureId = $featureId;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CURRENT_STRUCTURE_FEATURE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeString($this->featureId);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->featureId = $reader->readString();
    }
}