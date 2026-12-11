<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use raspberry\utils\UUID;

use UnexpectedValueException;

use function count;

class EmoteListPacket implements Packet{

    private const int MAX_EMOTES = 6;

    public int $actorRuntimeId = 0;

    /** @var list<UUID> */
    public array $emoteIds = [];

    /**
     * @param list<UUID> $emoteIds
     */
    public static function create(int $actorRuntimeId, array $emoteIds) : self{
        $packet = new self();
        $packet->actorRuntimeId = $actorRuntimeId;
        $packet->emoteIds = $emoteIds;
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::EMOTE_LIST_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $count = count($this->emoteIds);

        if($count > self::MAX_EMOTES){
            throw new UnexpectedValueException("Too many equipped emotes");
        }

        $writer->writeUnsignedVarLong($this->actorRuntimeId);
        $writer->writeUnsignedVarInt($count);

        foreach($this->emoteIds as $emoteId){
            $writer->writeUuid($emoteId);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->actorRuntimeId = $reader->readUnsignedVarLong();
        $count = $reader->readUnsignedVarInt();

        if($count > self::MAX_EMOTES){
            throw new UnexpectedValueException("Too many equipped emotes");
        }

        $this->emoteIds = [];

        for($i = 0; $i < $count; ++$i){
            $this->emoteIds[] = $reader->readUuid();
        }
    }
}
