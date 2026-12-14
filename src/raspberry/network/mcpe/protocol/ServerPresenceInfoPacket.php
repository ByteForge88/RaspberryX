<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use InvalidArgumentException;

use function strlen;

class ServerPresenceInfoPacket implements Packet{

    public const int MAX_PRESENCE_ID_BYTES = 50;

    public ?string $richPresenceId;

    public bool $hasConfiguration;

    public function __construct(?string $richPresenceId = null, bool $hasConfiguration = false){
        if($richPresenceId !== null && strlen($richPresenceId) > self::MAX_PRESENCE_ID_BYTES){
            throw new InvalidArgumentException("Rich presence ID is too long");
        }

        $this->richPresenceId = $richPresenceId;
        $this->hasConfiguration = $hasConfiguration || $richPresenceId !== null;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SERVER_PRESENCE_INFO_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeBool($this->hasConfiguration);

        if($this->hasConfiguration){
            $writer->writeBool($this->richPresenceId !== null);

            if($this->richPresenceId !== null){
                $writer->writeString($this->richPresenceId, self::MAX_PRESENCE_ID_BYTES);
            }
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->hasConfiguration = $reader->readBool();
        $this->richPresenceId = $this->hasConfiguration && $reader->readBool() ? $reader->readString(self::MAX_PRESENCE_ID_BYTES) : null;
    }
}