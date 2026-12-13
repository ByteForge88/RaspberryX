<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

class UpdateAdventureSettingsPacket implements Packet{

    public bool $noPvM;

    public bool $noMvP;

    public bool $immutableWorld;

    public bool $showNameTags;

    public bool $autoJump;

    public function __construct(bool $noPvM = false, bool $noMvP = false, bool $immutableWorld = false, bool $showNameTags = false, bool $autoJump = true){
        $this->noPvM = $noPvM;
        $this->noMvP = $noMvP;
        $this->immutableWorld = $immutableWorld;
        $this->showNameTags = $showNameTags;
        $this->autoJump = $autoJump;
    }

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