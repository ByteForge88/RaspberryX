<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

class ServerboundDiagnosticsPacket implements Packet{

    private const array AVERAGE_NAMES = [
        "framesPerSecond", "serverSimTickMs", "clientSimTickMs", "beginFrameMs", "inputMs",
        "renderMs", "endFrameMs", "remainderPercent", "unaccountedPercent"
    ];

    /**
     * @var array<string, float>
     */
    public array $averages = [];

    /**
     * @var list<array{int, int}> Category and bytes
     */
    public array $memoryCounters = [];

    /**
     * @var list<array{string, string, int, int, ?array{float, float, float}, ?string}> Name, entity, nanoseconds, percentage, position and dimension
     */
    public array $entityTimings = [];

    /**
     * @var list<array{string, int, int, int}> Name, system index, nanoseconds and percentage
     */
    public array $systemTimings = [];

    /**
     * @var list<array{string, int}>|null Category name and system index
     */
    public ?array $systemCategories = null;

    /**
     * @var list<array{string, string, int, int, int}> Label, indentation, and high, mid and low cost in nanoseconds
     */
    public array $whiskerScopes = [];

    public static function getPacketId() : int{
        return ProtocolPacketIds::SERVERBOUND_DIAGNOSTICS_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        foreach(self::AVERAGE_NAMES as $name){
            $writer->writeFloat($this->averages[$name] ?? 0.0);
        }

        $writer->writeUnsignedVarInt(count($this->memoryCounters));
        foreach($this->memoryCounters as [$category, $bytes]){
            $writer->writeByte($category);
            $writer->writeLong($bytes);
        }

        $writer->writeUnsignedVarInt(count($this->entityTimings));
        foreach($this->entityTimings as [$name, $entity, $nanos, $percent, $pos, $dimension]){
            $writer->writeString($name);
            $writer->writeString($entity);
            $writer->writeLong($nanos);
            $writer->writeByte($percent);
            $writer->writeBool($pos !== null);

            if($pos !== null){
                $writer->writeFloat($pos[0]);
                $writer->writeFloat($pos[1]);
                $writer->writeFloat($pos[2]);
            }

            $writer->writeBool($dimension !== null);
            if($dimension !== null){
                $writer->writeString($dimension);
            }
        }

        $writer->writeUnsignedVarInt(count($this->systemTimings));
        foreach($this->systemTimings as [$name, $index, $nanos, $percent]){
            $writer->writeString($name);
            $writer->writeLong($index);
            $writer->writeLong($nanos);
            $writer->writeByte($percent);
        }

        $writer->writeBool($this->systemCategories !== null);
        if($this->systemCategories !== null){
            $writer->writeUnsignedVarInt(count($this->systemCategories));
            foreach($this->systemCategories as [$name, $index]){
                $writer->writeString($name);
                $writer->writeLong($index);
            }
        }

        $writer->writeUnsignedVarInt(count($this->whiskerScopes));
        foreach($this->whiskerScopes as [$label, $indentation, $high, $mid, $low]){
            $writer->writeString($label);
            $writer->writeString($indentation);
            $writer->writeLong($high);
            $writer->writeLong($mid);
            $writer->writeLong($low);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        $this->averages = [];
        foreach(self::AVERAGE_NAMES as $name){
            $this->averages[$name] = $reader->readFloat();
        }

        $this->memoryCounters = [];
        for($i = 0, $count = self::readCount($reader, 111); $i < $count; ++$i){
            $this->memoryCounters[] = [$reader->readByte(), $reader->readLong()];
        }

        $this->entityTimings = [];
        for($i = 0, $count = self::readCount($reader); $i < $count; ++$i){
            $this->entityTimings[] = [
                $reader->readString(), $reader->readString(), $reader->readLong(), $reader->readByte(),
                $reader->readBool() ? [$reader->readFloat(), $reader->readFloat(), $reader->readFloat()] : null,
                $reader->readBool() ? $reader->readString() : null
            ];
        }

        $this->systemTimings = [];
        for($i = 0, $count = self::readCount($reader); $i < $count; ++$i){
            $this->systemTimings[] = [$reader->readString(), $reader->readLong(), $reader->readLong(), $reader->readByte()];
        }

        $this->systemCategories = null;
        if($reader->readBool()){
            $this->systemCategories = [];
            for($i = 0, $count = self::readCount($reader); $i < $count; ++$i){
                $this->systemCategories[] = [$reader->readString(), $reader->readLong()];
            }
        }

        $this->whiskerScopes = [];
        for($i = 0, $count = self::readCount($reader, 33); $i < $count; ++$i){
            $this->whiskerScopes[] = [$reader->readString(), $reader->readString(), $reader->readLong(), $reader->readLong(), $reader->readLong()];
        }
    }

    private static function readCount(BinaryReader $reader, int $limit = PHP_INT_MAX) : int{
        $count = $reader->readUnsignedVarInt();

        if($count > $limit || $count > $reader->remaining()){
            throw new UnexpectedValueException("Invalid diagnostics entry count");
        }

        return $count;
    }
}