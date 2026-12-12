<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;
use raspberry\network\mcpe\protocol\types\CameraAimAssist;
use raspberry\network\mcpe\protocol\types\CameraAimAssistTargetMode;

use UnexpectedValueException;

class CameraAimAssistPacket implements Packet{

    public const int SET = 0;
    public const int CLEAR = 1;

    public function __construct(
        public string $presetId = "",
        public float $xAngle = CameraAimAssist::DEFAULT_X_ANGLE,
        public float $yAngle = CameraAimAssist::DEFAULT_Y_ANGLE,
        public float $distance = CameraAimAssist::DEFAULT_DISTANCE,
        public CameraAimAssistTargetMode $targetMode = CameraAimAssistTargetMode::ANGLE,
        public int $action = self::SET,
        public bool $showDebugRender = false
    ){}

    public static function set(CameraAimAssist $settings) : self{
        return new self(
            $settings->presetId ?? "",
            $settings->xAngle ?? CameraAimAssist::DEFAULT_X_ANGLE,
            $settings->yAngle ?? CameraAimAssist::DEFAULT_Y_ANGLE,
            $settings->distance ?? CameraAimAssist::DEFAULT_DISTANCE,
            $settings->targetMode ?? CameraAimAssistTargetMode::ANGLE
        );
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CAMERA_AIM_ASSIST_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeString($this->presetId, 256);
        $writer->writeFloat($this->xAngle);
        $writer->writeFloat($this->yAngle);
        $writer->writeFloat($this->distance);
        $writer->writeByte($this->targetMode->value);
        $writer->writeByte($this->action);
        $writer->writeBool($this->showDebugRender);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->presetId = $reader->readString(256);
        $this->xAngle = $reader->readFloat();
        $this->yAngle = $reader->readFloat();
        $this->distance = $reader->readFloat();
        $this->targetMode = CameraAimAssistTargetMode::tryFrom($reader->readByte()) ?? throw new UnexpectedValueException("Invalid camera aim-assist target mode");
        $this->action = $reader->readByte();
        $this->showDebugRender = $reader->readBool();
    }
}