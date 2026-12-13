<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class ClientboundDataDrivenUIShowScreenPacket implements Packet{

    public const int MAX_SCREEN_ID_LENGTH = 500;

    public string $screenId;
    public int $formId;
    public ?int $dataInstanceId;

    public function __construct(string $screenId = "", int $formId = 0, ?int $dataInstanceId = null){
        $this->screenId = $screenId;
        $this->formId = $formId;
        $this->dataInstanceId = $dataInstanceId;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CLIENTBOUND_DATA_DRIVEN_UI_SHOW_SCREEN_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeString($this->screenId, self::MAX_SCREEN_ID_LENGTH);
        $writer->writeUnsignedInt($this->formId);
        $writer->writeBool($this->dataInstanceId !== null);

        if($this->dataInstanceId !== null){
            $writer->writeUnsignedInt($this->dataInstanceId);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->screenId = $reader->readString(self::MAX_SCREEN_ID_LENGTH);
        $this->formId = $reader->readUnsignedInt();
        $this->dataInstanceId = $reader->readBool() ? $reader->readUnsignedInt() : null;
    }
}