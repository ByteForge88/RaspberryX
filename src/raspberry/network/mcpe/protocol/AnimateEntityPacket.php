<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use function count;

class AnimateEntityPacket implements Packet{

    public string $animation = "";
    public string $nextState = "default";
    public string $stopExpression = "0";
    public int $stopExpressionVersion = 0;
    public string $controller = "__runtime_controller";
    public float $blendOutTime = 0.0;

    /** @var list<int> */
    public array $actorRuntimeIds = [];

    public static function getPacketId() : int{
        return ProtocolPacketIds::ANIMATE_ENTITY_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeString($this->animation);
        $writer->writeString($this->nextState);
        $writer->writeString($this->stopExpression);
        $writer->writeInt($this->stopExpressionVersion);
        $writer->writeString($this->controller);
        $writer->writeFloat($this->blendOutTime);
        $writer->writeUnsignedVarInt(count($this->actorRuntimeIds));

        foreach($this->actorRuntimeIds as $id){
            $writer->writeUnsignedVarLong($id);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->animation = $reader->readString();
        $this->nextState = $reader->readString();
        $this->stopExpression = $reader->readString();
        $this->stopExpressionVersion = $reader->readInt();
        $this->controller = $reader->readString();
        $this->blendOutTime = $reader->readFloat();
        $count = $reader->readUnsignedVarInt();
        $this->actorRuntimeIds = [];

        for($i = 0; $i < $count; ++$i){
            $this->actorRuntimeIds[] = $reader->readUnsignedVarLong();
        }
    }
}
