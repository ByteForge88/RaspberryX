<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\protocol\types\CameraAimAssistActorPriority;

use UnexpectedValueException;

use function array_values;
use function count;
use function intdiv;

class CameraAimAssistActorPriorityPacket implements Packet{

    /**
     * @var list<CameraAimAssistActorPriority>
     */
    public array $priorities;

    public function __construct(CameraAimAssistActorPriority ...$priorities){
        $this->priorities = array_values($priorities);
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CAMERA_AIM_ASSIST_ACTOR_PRIORITY_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarInt(count($this->priorities));

        foreach($this->priorities as $entry){
            $writer->writeInt($entry->presetIndex);
            $writer->writeInt($entry->categoryIndex);
            $writer->writeInt($entry->actorIndex);
            $writer->writeInt($entry->priority);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $count = $reader->readUnsignedVarInt();

        if($count > intdiv($reader->remaining(), 16)){
            throw new UnexpectedValueException("Invalid aim-assist actor priority count");
        }

        $this->priorities = [];

        for($i = 0; $i < $count; ++$i){
            $this->priorities[] = new CameraAimAssistActorPriority($reader->readInt(), $reader->readInt(), $reader->readInt(), $reader->readInt());
        }
    }
}