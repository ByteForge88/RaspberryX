<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class PartyDestinationCookieResponsePacket implements Packet{

    public string $cookie;

    public bool $accepted;

    public function __construct(string $cookie = "", bool $accepted = false){
        $this->cookie = $cookie;
        $this->accepted = $accepted;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::PARTY_DESTINATION_COOKIE_RESPONSE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeString($this->cookie, SendPartyDestinationCookiePacket::MAX_COOKIE_BYTES);
        $writer->writeBool($this->accepted);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->cookie = $reader->readString(SendPartyDestinationCookiePacket::MAX_COOKIE_BYTES);
        $this->accepted = $reader->readBool();
    }
}