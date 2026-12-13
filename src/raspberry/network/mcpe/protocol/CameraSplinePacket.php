<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\protocol\types\CameraSpline;

use UnexpectedValueException;

use function count;

class CameraSplinePacket implements Packet{

    /**
     * @var list<CameraSpline>
     */
    private array $splines;

    /**
     * @param list<CameraSpline> $splines
     */
    public function __construct(array $splines = []){
        $this->splines = $splines;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CAMERA_SPLINE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarInt(count($this->splines));

        foreach($this->splines as $spline){
            $spline->write($writer);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException("CameraSplinePacket is only sent by the server");
    }
}