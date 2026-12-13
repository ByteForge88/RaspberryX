<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\protocol\types\PrimitiveShape;

use UnexpectedValueException;

use function count;

class PrimitiveShapesPacket implements Packet{

    /**
     * @var list<PrimitiveShape>
     */
    private array $shapes;

    /**
     * @param list<PrimitiveShape> $shapes
     */
    public function __construct(array $shapes = []){
        $this->shapes = $shapes;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::PRIMITIVE_SHAPES_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarInt(count($this->shapes));

        foreach($this->shapes as $shape){
            $shape->write($writer);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException("PrimitiveShapesPacket is only sent by the server");
    }
}