<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use raspberry\player\PlayerPartyInfo;

class PartyChangedPacket implements Packet{

    public ?PlayerPartyInfo $party;

    public function __construct(?PlayerPartyInfo $party = null){
        $this->party = $party;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::PARTY_CHANGED_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $party = $this->party;
        $writer->writeBool($party !== null);

        if($party !== null){
            $writer->writeString($party->id, PlayerPartyInfo::MAX_ID_BYTES);
            $writer->writeBool($party->leader);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->party = null;

        if($reader->readBool()){
            $id = $reader->readString(PlayerPartyInfo::MAX_ID_BYTES);
            $leader = $reader->readBool();
            $this->party = $id !== "" ? new PlayerPartyInfo($id, $leader) : null;
        }
    }
}