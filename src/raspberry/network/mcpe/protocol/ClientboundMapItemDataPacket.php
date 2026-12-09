<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use InvalidArgumentException;
use UnexpectedValueException;

use function count;
use function is_int;
use function strlen;

class ClientboundMapItemDataPacket implements Packet{

    public const int SIZE = 128;

    public int $mapId;
    public int $dimension;
    public bool $locked = false;
    public int $x;
    public int $y;
    public int $z;
    public ?int $scale = null;

    /** @var list<int>|null */
    public ?array $includedMaps = null;

    /** @var list<int|array{int, int, int}>|null entity IDs or block positions */
    public ?array $trackedObjects = null;

    /** @var list<array{int, int, int, int, string, int}>|null type, rotation, x, y, label and BGRA */
    public ?array $decorations = null;

    public int $width = self::SIZE;
    public int $height = self::SIZE;
    public int $offsetX = 0;
    public int $offsetY = 0;

    /** Texture bytes from MapData in BGRA order. */
    public ?string $pixels = null;

    public static function getPacketId() : int{
        return ProtocolPacketIds::CLIENTBOUND_MAP_ITEM_DATA_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeVarLong($this->mapId);
        $writer->writeByte($this->dimension);
        $writer->writeBool($this->locked);
        $writer->writeVarInt($this->x);
        $writer->writeVarInt($this->y);
        $writer->writeVarInt($this->z);

        $writer->writeBool($this->includedMaps !== null);
        if($this->includedMaps !== null){
            $writer->writeUnsignedVarInt(count($this->includedMaps));
            foreach($this->includedMaps as $id){
                $writer->writeVarLong($id);
            }
        }

        $writer->writeBool($this->scale !== null);
        if($this->scale !== null){
            $writer->writeByte($this->scale);
        }

        $writer->writeBool($this->trackedObjects !== null);
        if($this->trackedObjects !== null){
            $writer->writeUnsignedVarInt(count($this->trackedObjects));
            foreach($this->trackedObjects as $object){
                if(is_int($object)){
                    $writer->writeInt(0);
                    $writer->writeBool(true);
                    $writer->writeVarLong($object);
                    $writer->writeBool(false);
                }else{
                    $writer->writeInt(1);
                    $writer->writeBool(false);
                    $writer->writeBool(true);
                    foreach($object as $coordinate){
                        $writer->writeVarInt($coordinate);
                    }
                }
            }
        }

        $writer->writeBool($this->decorations !== null);
        if($this->decorations !== null){
            $writer->writeUnsignedVarInt(count($this->decorations));
            foreach($this->decorations as [$type, $rotation, $x, $y, $label, $color]){
                $writer->writeByte($type);
                $writer->writeByte($rotation);
                $writer->writeByte($x & 0xff);
                $writer->writeByte($y & 0xff);
                $writer->writeString($label);
                $writer->writeUnsignedInt($color, false);
            }
        }

        if($this->pixels === null){
            $writer->writeBytes("\x00\x00\x00\x00\x00");
            return;
        }

        $pixelLength = strlen($this->pixels);

        if($this->width < 1 || $this->height < 1 || $this->offsetX < 0 || $this->offsetY < 0 ||
            $this->offsetX + $this->width > self::SIZE || $this->offsetY + $this->height > self::SIZE ||
            $pixelLength !== $this->width * $this->height * 4){
            throw new InvalidArgumentException("Invalid map texture area");
        }

        foreach([$this->width, $this->height, $this->offsetX, $this->offsetY] as $value){
            $writer->writeBool(true);
            $writer->writeVarInt($value);
        }

        $writer->writeBool(true);
        $writer->writeUnsignedVarInt($this->width * $this->height);

        // Bedrock sends RGBA. Saved textures and the plugin API use BGRA.
        $pixels = $this->pixels;
        for($i = 0; $i < $pixelLength; $i += 4){
            $pixels[$i] = $this->pixels[$i + 2];
            $pixels[$i + 2] = $this->pixels[$i];
        }

        $writer->writeBytes($pixels);
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException("ClientboundMapItemDataPacket is server-to-client only");
    }
}
