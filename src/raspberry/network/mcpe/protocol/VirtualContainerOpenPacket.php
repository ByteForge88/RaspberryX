<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\protocol\types\ItemInstance;
use raspberry\network\mcpe\serializer\ItemStackSerializer;

use UnexpectedValueException;

use function count;

class VirtualContainerOpenPacket implements Packet{

    public const int MAX_SLOTS = 54;
    public const int MAX_TITLE_BYTES = 256;

    /**
     * @param list<ItemInstance> $slots
     */
    public function __construct(
        public int $windowId = 0,
        public int $sessionId = 0,
        public string $title = "",
        public array $slots = []
    ){}

    public static function getPacketId() : int{
        return ProtocolPacketIds::VIRTUAL_CONTAINER_OPEN_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeByte($this->windowId);
        $writer->writeUnsignedVarLong($this->sessionId);
        $writer->writeString($this->title);
        $writer->writeUnsignedVarInt(count($this->slots));

        foreach($this->slots as $item){
            ItemStackSerializer::writeInstance($writer, $item->stack, $item->stackNetworkId);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException("VirtualContainerOpenPacket is only sent by the server");
    }
}