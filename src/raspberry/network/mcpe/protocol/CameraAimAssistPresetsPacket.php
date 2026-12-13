<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\protocol\types\CameraAimAssistCategory;
use raspberry\network\mcpe\protocol\types\CameraAimAssistPreset;

use UnexpectedValueException;

use function count;

class CameraAimAssistPresetsPacket implements Packet{

    public const int SET = 0;
    public const int ADD = 1;

    /**
     * @var list<CameraAimAssistCategory>
     */
    private array $categories;

    /**
     * @var list<CameraAimAssistPreset>
     */
    private array $presets;

    private int $operation;

    /**
     * @param list<CameraAimAssistCategory> $categories
     * @param list<CameraAimAssistPreset> $presets
     */
    public function __construct(array $categories = [], array $presets = [], int $operation = self::SET){
        $this->categories = $categories;
        $this->presets = $presets;
        $this->operation = $operation;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CAMERA_AIM_ASSIST_PRESETS_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarInt(count($this->categories));
        foreach($this->categories as $category){
            $category->write($writer);
        }

        $writer->writeUnsignedVarInt(count($this->presets));
        foreach($this->presets as $preset){
            $preset->write($writer);
        }

        $writer->writeByte($this->operation);
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException("CameraAimAssistPresetsPacket is only sent by the server");
    }
}