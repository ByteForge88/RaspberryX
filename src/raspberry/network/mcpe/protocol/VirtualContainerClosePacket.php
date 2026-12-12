<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\protocol\types\inventory\VirtualContainerCloseCause;
use raspberry\network\mcpe\protocol\types\inventory\VirtualContainerCloseKind;

use UnexpectedValueException;

class VirtualContainerClosePacket implements Packet{

    public function __construct(
        public int $sessionId = 0,
        public VirtualContainerCloseKind $kind = VirtualContainerCloseKind::CLOSED,
        public VirtualContainerCloseCause $cause = VirtualContainerCloseCause::UNKNOWN
    ){}

    public static function getPacketId() : int{
        return ProtocolPacketIds::VIRTUAL_CONTAINER_CLOSE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarLong($this->sessionId);
        $writer->writeByte($this->kind->value);
        $writer->writeByte($this->cause->value);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->sessionId = $reader->readUnsignedVarLong();
        $this->kind = VirtualContainerCloseKind::tryFrom($reader->readByte()) ?? throw new UnexpectedValueException("Invalid virtual container close kind");
        $this->cause = VirtualContainerCloseCause::tryFrom($reader->readByte()) ?? throw new UnexpectedValueException("Invalid virtual container close cause");
    }
}