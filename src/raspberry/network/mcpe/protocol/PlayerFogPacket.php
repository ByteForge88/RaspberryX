<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

use function count;

class PlayerFogPacket implements Packet{

    /** @var list<string> */
    public array $stack = [];

    /** @param list<string> $stack */
    public static function create(array $stack) : self{
        $packet = new self;
        $packet->stack = $stack;
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::PLAYER_FOG_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarInt(count($this->stack));

        foreach($this->stack as $fog){
            $writer->writeString($fog);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $count = $reader->readUnsignedVarInt();

        if($count > $reader->remaining()){
            throw new UnexpectedValueException("Invalid fog stack size");
        }

        $this->stack = [];

        for($i = 0; $i < $count; ++$i){
            $this->stack[] = $reader->readString();
        }
    }
}
