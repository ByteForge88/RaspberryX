<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

use function count;

class SetHudPacket implements Packet{

    public const int PAPER_DOLL = 0;
    public const int ARMOR = 1;
    public const int TOOL_TIPS = 2;
    public const int TOUCH_CONTROLS = 3;
    public const int CROSSHAIR = 4;
    public const int HOTBAR = 5;
    public const int HEALTH = 6;
    public const int PROGRESS_BAR = 7;
    public const int HUNGER = 8;
    public const int AIR_BUBBLES = 9;
    public const int HORSE_HEALTH = 10;
    public const int STATUS_EFFECTS = 11;
    public const int ITEM_TEXT = 12;

    public const int HIDE = 0;
    public const int RESET = 1;

    /** @var list<int> */
    public array $elements = [];

    public int $visibility = self::RESET;

    /** @param list<int> $elements */
    public static function create(array $elements, int $visibility) : self{
        $packet = new self;
        $packet->elements = $elements;
        $packet->visibility = $visibility;
        return $packet;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SET_HUD_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarInt(count($this->elements));

        foreach($this->elements as $element){
            $writer->writeVarInt($element);
        }

        $writer->writeVarInt($this->visibility);
    }

    public function decodePayload(BinaryReader $reader) : void{
        $count = $reader->readUnsignedVarInt();

        if($count >= $reader->remaining()){
            throw new UnexpectedValueException("Invalid HUD element count");
        }

        $this->elements = [];

        for($i = 0; $i < $count; ++$i){
            $this->elements[] = $reader->readVarInt();
        }

        $this->visibility = $reader->readVarInt();
    }
}
