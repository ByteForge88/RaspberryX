<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\math\Vector3;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use InvalidArgumentException;
use UnexpectedValueException;

use function abs;
use function strlen;

class ClientboundDebugRendererPacket implements Packet{

    private const string CLEAR = "cleardebugmarkers";

    private const string ADD_CUBE = "adddebugmarkercube";

    private const float MAX_FLOAT = 3.4028234663852886e38;

    private ?Vector3 $position = null;

    private string $text = "";

    private int $argb = 0;

    private int $milliseconds = 0;

    public static function addCube(Vector3 $position, string $text, int $argb, int $milliseconds) : self{
        if(!(abs($position->x) <= self::MAX_FLOAT && abs($position->y) <= self::MAX_FLOAT && abs($position->z) <= self::MAX_FLOAT) ||
            $milliseconds <= 0 || $argb < 0 || $argb > 0xffffffff || strlen($text) > 4096){
            throw new InvalidArgumentException("Invalid debug marker position, text, color or duration");
        }

        $packet = new self;
        $packet->position = clone $position;
        $packet->text = $text;
        $packet->argb = $argb;
        $packet->milliseconds = $milliseconds;
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CLIENTBOUND_DEBUG_RENDERER_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $position = $this->position;
        $writer->writeString($position === null ? self::CLEAR : self::ADD_CUBE);
        $writer->writeBool($position !== null);

        if($position !== null){
            $writer->writeString($this->text, 4096);
            $writer->writeFloat($position->x);
            $writer->writeFloat($position->y);
            $writer->writeFloat($position->z);
            $writer->writeUnsignedInt($this->argb);
            $writer->writeLong($this->milliseconds);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException("ClientboundDebugRendererPacket is only sent by the server");
    }
}