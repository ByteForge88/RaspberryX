<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\protocol\types\EntityPropertyOverrideAction;

use UnexpectedValueException;

class PlayerUpdateEntityOverridesPacket implements Packet{

    private const array ACTION_NAMES = ["clearoverrides", "removeoverride", "setintoverride", "setfloatoverride"];

    public int $actorUniqueId;
    public int $propertyIndex;
    public EntityPropertyOverrideAction $action;
    public int|float|null $value;

    public function __construct(int $actorUniqueId = 0, int $propertyIndex = 0, EntityPropertyOverrideAction $action = EntityPropertyOverrideAction::CLEAR_ALL, int|float|null $value = null){
        $this->actorUniqueId = $actorUniqueId;
        $this->propertyIndex = $propertyIndex;
        $this->action = $action;
        $this->value = $value;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::PLAYER_UPDATE_ENTITY_OVERRIDES_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeVarLong($this->actorUniqueId);
        $writer->writeUnsignedVarInt($this->propertyIndex);
        $writer->writeUnsignedVarInt($this->action->value);
        $writer->writeString(self::ACTION_NAMES[$this->action->value], 32);

        if($this->action === EntityPropertyOverrideAction::SET_INT){
            $writer->writeInt($this->value);
        }elseif($this->action === EntityPropertyOverrideAction::SET_FLOAT){
            $writer->writeFloat($this->value);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->actorUniqueId = $reader->readVarLong();
        $this->propertyIndex = $reader->readUnsignedVarInt();
        $this->action = EntityPropertyOverrideAction::tryFrom($reader->readUnsignedVarInt()) ??
            throw new UnexpectedValueException("Unknown entity property override action");

        if($reader->readString(32) !== self::ACTION_NAMES[$this->action->value]){
            throw new UnexpectedValueException("Entity property override action name does not match");
        }

        $this->value = match($this->action){
            EntityPropertyOverrideAction::SET_INT => $reader->readInt(),
            EntityPropertyOverrideAction::SET_FLOAT => $reader->readFloat(),
            default => null
        };
    }
}