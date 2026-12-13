<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\protocol\types\CameraPreset;

class CameraPresetsPacket implements Packet{

    /**
     * @var list<CameraPreset>
     */
    public array $presets;

    /**
     * @param list<CameraPreset> $presets
     */
    public function __construct(array $presets = []){
        $this->presets = $presets;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CAMERA_PRESETS_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarInt(count($this->presets));

        foreach($this->presets as $preset){
            $preset->write($writer);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $count = $reader->readUnsignedVarInt();
        $this->presets = [];

        for($i = 0; $i < $count; ++$i){
            $this->presets[] = CameraPreset::read($reader);
        }
    }
}