<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use raspberry\network\mcpe\protocol\types\StoreOfferRedirectType;

use raspberry\utils\UUID;

use LogicException;
use UnexpectedValueException;

class ShowStoreOfferPacket implements Packet{

    public ?UUID $offerId;

    public StoreOfferRedirectType $redirectType;

    public function __construct(?UUID $offerId = null, StoreOfferRedirectType $redirectType = StoreOfferRedirectType::MARKETPLACE_OFFER){
        $this->offerId = $offerId;
        $this->redirectType = $redirectType;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SHOW_STORE_OFFER_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUuid($this->offerId ?? throw new LogicException("A store offer UUID is required"));
        $writer->writeByte($this->redirectType->value);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->offerId = $reader->readUuid();
        $this->redirectType = StoreOfferRedirectType::tryFrom($reader->readByte()) ?? throw new UnexpectedValueException("Invalid store offer redirect type");
    }
}