<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\protocol\types\inventory\CursorItemDragState;

use UnexpectedValueException;

class ServerboundCursorItemDragPacket implements Packet{

    public CursorItemDragState $state;

    public function __construct(CursorItemDragState $state = CursorItemDragState::STOP){
        $this->state = $state;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SERVERBOUND_CURSOR_ITEM_DRAG_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeByte($this->state->value);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->state = CursorItemDragState::tryFrom($reader->readByte()) ?? throw new UnexpectedValueException("Invalid cursor item drag state");
    }
}