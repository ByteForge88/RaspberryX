<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\nbt\NbtSerializer;
use raspberry\nbt\tag\CompoundTag;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class UpdateTradePacket implements Packet{

    public int $windowId;
    public int $type;
    public int $size;
    public int $tier;
    public int $merchantId;
    public int $playerId;
    public string $title;
    public bool $newScreen;
    public bool $economyTrade;
    public CompoundTag $offers;

    public function __construct(int $windowId = 0, int $type = 0, int $size = 0, int $tier = 0, int $merchantId = -1,
        int $playerId = -1, string $title = "", bool $newScreen = true, bool $economyTrade = true, ?CompoundTag $offers = null){
        $this->windowId = $windowId;
        $this->type = $type;
        $this->size = $size;
        $this->tier = $tier;
        $this->merchantId = $merchantId;
        $this->playerId = $playerId;
        $this->title = $title;
        $this->newScreen = $newScreen;
        $this->economyTrade = $economyTrade;
        $this->offers = $offers ?? new CompoundTag();
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::UPDATE_TRADE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeByte($this->windowId);
        $writer->writeByte($this->type);
        $writer->writeVarInt($this->size);
        $writer->writeVarInt($this->tier);
        $writer->writeVarLong($this->merchantId);
        $writer->writeVarLong($this->playerId);
        $writer->writeString($this->title);
        $writer->writeBool($this->newScreen);
        $writer->writeBool($this->economyTrade);
        $writer->writeBytes(NbtSerializer::network()->write($this->offers, "Offers"));
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->windowId = $reader->readByte();
        $this->type = $reader->readByte();
        $this->size = $reader->readVarInt();
        $this->tier = $reader->readVarInt();
        $this->merchantId = $reader->readVarLong();
        $this->playerId = $reader->readVarLong();
        $this->title = $reader->readString();
        $this->newScreen = $reader->readBool();
        $this->economyTrade = $reader->readBool();
        $this->offers = NbtSerializer::network()->readFrom($reader);
    }
}