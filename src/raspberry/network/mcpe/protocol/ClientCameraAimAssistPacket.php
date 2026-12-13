<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

class ClientCameraAimAssistPacket implements Packet{

    public const int SET = 0;
    public const int CLEAR = 1;

    public string $cameraPreset;

    public int $action;

    public bool $allowAimAssist;

    public function __construct(string $cameraPreset = "", int $action = self::SET, bool $allowAimAssist = false){
        $this->cameraPreset = $cameraPreset;
        $this->action = $action;
        $this->allowAimAssist = $allowAimAssist;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CLIENT_CAMERA_AIM_ASSIST_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeString($this->cameraPreset, 256);
        $writer->writeByte($this->action);
        $writer->writeBool($this->allowAimAssist);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->cameraPreset = $reader->readString(256);
        $this->action = $reader->readByte();
        $this->allowAimAssist = $reader->readBool();

        if($this->action !== self::SET && $this->action !== self::CLEAR){
            throw new UnexpectedValueException("Invalid client camera aim-assist action");
        }
    }
}