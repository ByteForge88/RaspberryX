<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use raspberry\network\mcpe\protocol\types\PartyDestinationCookieIntent;

use InvalidArgumentException;
use UnexpectedValueException;

use function strlen;

class SendPartyDestinationCookiePacket implements Packet{

    public const int MAX_COOKIE_BYTES = 2048;
    public const int MAX_DESTINATION_BYTES = 64;

    public readonly string $cookie;

    public readonly PartyDestinationCookieIntent $intent;

    public readonly string $destinationName;

    public function __construct(string $cookie = "", PartyDestinationCookieIntent $intent = PartyDestinationCookieIntent::NOTIFY, string $destinationName = ""){
        if(strlen($cookie) > self::MAX_COOKIE_BYTES || strlen($destinationName) > self::MAX_DESTINATION_BYTES){
            throw new InvalidArgumentException("Invalid party destination cookie or destination name");
        }

        $this->cookie = $cookie;
        $this->intent = $intent;
        $this->destinationName = $destinationName;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SEND_PARTY_DESTINATION_COOKIE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeString($this->cookie, self::MAX_COOKIE_BYTES);
        $writer->writeString($this->intent->value);
        $writer->writeString($this->destinationName, self::MAX_DESTINATION_BYTES);
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException("SendPartyDestinationCookiePacket is only sent by the server");
    }
}