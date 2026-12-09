<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

class ServerSettingsResponsePacket extends ModalFormRequestPacket{

    public static function getPacketId() : int{
        return ProtocolPacketIds::SERVER_SETTINGS_RESPONSE_PACKET;
    }
}
