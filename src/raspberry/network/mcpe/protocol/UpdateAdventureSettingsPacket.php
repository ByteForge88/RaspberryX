<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class UpdateAdventureSettingsPacket implements Packet{

    public function __construct(
        public bool $noPvM = false,
        public bool $noMvP = false,
        public bool $immutableWorld = false,
        public bool $showNameTags = false,
        public bool $autoJump = true
    ){}

    public static function getPacketId() : int{
        return ProtocolPacketIds::UPDATE_ADVENTURE_SETTINGS_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeBool($this->noPvM);
        $writer->writeBool($this->noMvP);
        $writer->writeBool($this->immutableWorld);
        $writer->writeBool($this->showNameTags);
        $writer->writeBool($this->autoJump);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->noPvM = $reader->readBool();
        $this->noMvP = $reader->readBool();
        $this->immutableWorld = $reader->readBool();
        $this->showNameTags = $reader->readBool();
        $this->autoJump = $reader->readBool();
    }
}