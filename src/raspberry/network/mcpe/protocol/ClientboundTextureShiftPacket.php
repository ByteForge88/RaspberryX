<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\protocol\types\TextureShiftAction;

use UnexpectedValueException;

use function count;

class ClientboundTextureShiftPacket implements Packet{

    public TextureShiftAction $action;
    public string $collectionName;
    public string $fromStep;
    public string $toStep;

    /**
     * @var list<string>
     */
    public array $allSteps;

    public int $currentTicks;
    public int $totalTicks;
    public bool $enabled;

    /**
     * @param list<string> $allSteps
     */
    public function __construct(
        TextureShiftAction $action = TextureShiftAction::INVALID,
        string $collectionName = "",
        string $fromStep = "",
        string $toStep = "",
        array $allSteps = [],
        int $currentTicks = 0,
        int $totalTicks = 0,
        bool $enabled = true
    ){
        $this->action = $action;
        $this->collectionName = $collectionName;
        $this->fromStep = $fromStep;
        $this->toStep = $toStep;
        $this->allSteps = $allSteps;
        $this->currentTicks = $currentTicks;
        $this->totalTicks = $totalTicks;
        $this->enabled = $enabled;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CLIENTBOUND_TEXTURE_SHIFT_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeByte($this->action->value);
        $writer->writeString($this->collectionName);
        $writer->writeString($this->fromStep);
        $writer->writeString($this->toStep);
        $writer->writeUnsignedVarInt(count($this->allSteps));

        foreach($this->allSteps as $step){
            $writer->writeString($step);
        }

        $writer->writeUnsignedVarLong($this->currentTicks);
        $writer->writeUnsignedVarLong($this->totalTicks);
        $writer->writeBool($this->enabled);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->action = TextureShiftAction::tryFrom($reader->readByte()) ?? throw new UnexpectedValueException("Unknown texture shift action");
        $this->collectionName = $reader->readString();
        $this->fromStep = $reader->readString();
        $this->toStep = $reader->readString();
        $count = $reader->readUnsignedVarInt();

        if($count > $reader->remaining() - 3){
            throw new UnexpectedValueException("Invalid texture shift step count");
        }

        $this->allSteps = [];

        for($i = 0; $i < $count; ++$i){
            $this->allSteps[] = $reader->readString();
        }

        $this->currentTicks = $reader->readUnsignedVarLong();
        $this->totalTicks = $reader->readUnsignedVarLong();
        $this->enabled = $reader->readBool();
    }
}