<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

use function count;

class SetScoreboardIdentityPacket implements Packet{

    public const int TYPE_UPDATE = 0;
    public const int TYPE_REMOVE = 1;

    public int $type = self::TYPE_UPDATE;

    /** @var array<int, int|null> scoreboard ID => actor unique ID */
    public array $entries = [];

    /**
     * @param array<int, int|null> $entries
     */
    public static function create(int $type, array $entries) : self{
        $packet = new self;
        $packet->type = $type;
        $packet->entries = $entries;
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SET_SCOREBOARD_IDENTITY_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeByte($this->type);
        $writer->writeUnsignedVarInt(count($this->entries));

        foreach($this->entries as $id => $actorUniqueId){
            $writer->writeVarLong($id);
            $writer->writeBool($actorUniqueId !== null);

            if($actorUniqueId !== null){
                $writer->writeVarLong($actorUniqueId);
            }
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->type = $reader->readByte();
        $count = $reader->readUnsignedVarInt();

        if(($this->type !== self::TYPE_UPDATE && $this->type !== self::TYPE_REMOVE) || $count > $reader->remaining()){
            throw new UnexpectedValueException("Invalid scoreboard identity update");
        }

        $this->entries = [];

        for($i = 0; $i < $count; ++$i){
            $id = $reader->readVarLong();
            $this->entries[$id] = $reader->readBool() ? $reader->readVarLong() : null;
        }
    }
}
