<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

class PlayerArmorDamagePacket implements Packet{

    /**
     * @var array<int, int> Durability loss by armor slot
     */
    public array $damage;

    /**
     * @param array<int, int> $damage
     */
    public function __construct(array $damage = []){
        $this->damage = $damage;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::PLAYER_ARMOR_DAMAGE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarInt(count($this->damage));

        foreach($this->damage as $slot => $damage){
            $writer->writeVarInt($slot);
            $writer->writeShort($damage);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $count = $reader->readUnsignedVarInt();

        if($count > 5){
            throw new UnexpectedValueException("Too many armor slots");
        }

        $this->damage = [];

        for($i = 0; $i < $count; ++$i){
            $slot = $reader->readVarInt();
            $damage = $reader->readShort();

            if($slot < 0 || $slot > 4 || isset($this->damage[$slot])){
                throw new UnexpectedValueException("Invalid armor slot");
            }

            $this->damage[$slot] = $damage;
        }
    }
}