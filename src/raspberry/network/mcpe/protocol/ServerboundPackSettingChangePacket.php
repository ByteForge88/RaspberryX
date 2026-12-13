<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use raspberry\utils\UUID;

use LogicException;
use UnexpectedValueException;

use function count;
use function is_bool;
use function is_float;
use function is_string;

class ServerboundPackSettingChangePacket implements Packet{

    private const int NUMBER = 0;
    private const int BOOLEAN = 1;
    private const int STRING = 2;
    private const int STRING_LIST = 3;
    private const int MAX_NAME_LENGTH = 128;

    public ?UUID $packId;
    public string $settingName;

    /**
     * @var float|bool|string|list<string>
     */
    public float|bool|string|array $value;

    /**
     * @param float|bool|string|list<string> $value
     */
    public function __construct(?UUID $packId = null, string $settingName = "", float|bool|string|array $value = false){
        $this->packId = $packId;
        $this->settingName = $settingName;
        $this->value = $value;
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::SERVERBOUND_PACK_SETTING_CHANGE_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUuid($this->packId ?? throw new LogicException("Pack setting change needs a pack UUID"));
        $writer->writeString($this->settingName, self::MAX_NAME_LENGTH);

        if(is_float($this->value)){
            $writer->writeUnsignedVarInt(self::NUMBER);
            $writer->writeFloat($this->value);
        }elseif(is_bool($this->value)){
            $writer->writeUnsignedVarInt(self::BOOLEAN);
            $writer->writeBool($this->value);
        }elseif(is_string($this->value)){
            $writer->writeUnsignedVarInt(self::STRING);
            $writer->writeString($this->value);
        }else{
            $writer->writeUnsignedVarInt(self::STRING_LIST);
            $writer->writeUnsignedVarInt(count($this->value));

            foreach($this->value as $value){
                $writer->writeString($value);
            }
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->packId = $reader->readUuid();
        $this->settingName = $reader->readString(self::MAX_NAME_LENGTH);
        $this->value = match($reader->readUnsignedVarInt()){
            self::NUMBER => $reader->readFloat(),
            self::BOOLEAN => $reader->readBool(),
            self::STRING => $reader->readString(),
            self::STRING_LIST => self::readStringList($reader),
            default => throw new UnexpectedValueException("Unknown pack setting value type")
        };
    }

    /**
     * @return list<string>
     */
    private static function readStringList(BinaryReader $reader) : array{
        $count = $reader->readUnsignedVarInt();

        if($count > $reader->remaining()){
            throw new UnexpectedValueException("Invalid pack setting list size");
        }

        $values = [];

        for($i = 0; $i < $count; ++$i){
            $values[] = $reader->readString();
        }

        return $values;
    }
}