<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\block\entity\CommandBlockMode;
use raspberry\block\entity\CommandBlockSettings;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

class CommandBlockUpdatePacket implements Packet{

    public int $x;

    public int $y;

    public int $z;

    public CommandBlockSettings $settings;

    public ?int $minecartRuntimeId;

    public string $lastOutput;

    public bool $lastOutputIsRawMessage;

    public function __construct(int $x = 0, int $y = 0, int $z = 0, ?CommandBlockSettings $settings = null,
        ?int $minecartRuntimeId = null, string $lastOutput = "", bool $lastOutputIsRawMessage = false){
        $this->x = $x;
        $this->y = $y;
        $this->z = $z;
        $this->settings = $settings ?? new CommandBlockSettings();
        $this->minecartRuntimeId = $minecartRuntimeId;
        $this->lastOutput = $lastOutput;
        $this->lastOutputIsRawMessage = $lastOutputIsRawMessage;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::COMMAND_BLOCK_UPDATE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $settings = $this->settings;
        $writer->writeBool($this->minecartRuntimeId === null);

        if($this->minecartRuntimeId === null){
            $writer->writeVarInt($this->x);
            $writer->writeVarInt($this->y);
            $writer->writeVarInt($this->z);
            $writer->writeUnsignedVarInt($settings->mode->value);
            $writer->writeBool($settings->needsRedstone);
            $writer->writeBool($settings->conditional);
        }else{
            $writer->writeUnsignedVarLong($this->minecartRuntimeId);
        }

        $writer->writeString($settings->command);
        $writer->writeString($this->lastOutput);
        $writer->writeString($settings->name);
        $writer->writeString($settings->filteredName);
        $writer->writeBool($settings->trackOutput);
        $writer->writeInt($settings->tickDelay);
        $writer->writeBool($settings->executeOnFirstTick);
        $writer->writeBool($this->lastOutputIsRawMessage);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->minecartRuntimeId = null;
        $this->x = $this->y = $this->z = 0;
        $mode = CommandBlockMode::IMPULSE;
        $needsRedstone = true;
        $conditional = false;

        if($reader->readBool()){
            $this->x = $reader->readVarInt();
            $this->y = $reader->readVarInt();
            $this->z = $reader->readVarInt();
            $mode = CommandBlockMode::tryFrom($reader->readUnsignedVarInt()) ?? throw new UnexpectedValueException("Unknown command block mode");
            $needsRedstone = $reader->readBool();
            $conditional = $reader->readBool();
        }else{
            $this->minecartRuntimeId = $reader->readUnsignedVarLong();
        }

        $command = $reader->readString();
        $this->lastOutput = $reader->readString();
        $this->settings = new CommandBlockSettings($mode, $needsRedstone, $conditional, $command, $reader->readString(),
            $reader->readString(), $reader->readBool(), $reader->readInt(), $reader->readBool());
        $this->lastOutputIsRawMessage = $reader->readBool();
    }
}