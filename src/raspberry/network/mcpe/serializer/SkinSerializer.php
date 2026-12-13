<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\serializer;

use raspberry\entity\Skin;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

use function count;
use function intdiv;
use function json_validate;
use function strtolower;

class SkinSerializer{

    private const int ARM_SIZE_SLIM = 0;
    private const int ARM_SIZE_WIDE = 1;

    public static function write(BinaryWriter $writer, Skin $skin) : void{
        $writer->writeString($skin->skinId);
        $writer->writeString($skin->resourcePatch);
        $writer->writeUnsignedInt($skin->imageWidth);
        $writer->writeUnsignedInt($skin->imageHeight);
        $writer->writeString($skin->imageData);

        $writer->writeUnsignedVarInt(count($skin->animations));

        foreach($skin->animations as $animation){
            $writer->writeUnsignedInt($animation["width"]);
            $writer->writeUnsignedInt($animation["height"]);
            $writer->writeString($animation["data"]);
            $writer->writeUnsignedVarInt($animation["type"]);
            $writer->writeFloat($animation["frames"]);
            $writer->writeUnsignedVarInt($animation["expression"]);
        }

        $writer->writeUnsignedInt($skin->capeWidth);
        $writer->writeUnsignedInt($skin->capeHeight);
        $writer->writeString($skin->capeData);
        $writer->writeString($skin->geometryData);
        $writer->writeString($skin->geometryDataEngineVersion);
        $writer->writeString($skin->animationData);
        $writer->writeString($skin->capeId);
        $writer->writeString($skin->fullId);
        $writer->writeByte($skin->armSize === Skin::ARM_SIZE_SLIM ? self::ARM_SIZE_SLIM : self::ARM_SIZE_WIDE);
        $writer->writeUnsignedInt($skin->skinColor, false);
        $writer->writeUnsignedVarInt(count($skin->personaPieces));

        foreach($skin->personaPieces as $piece){
            $writer->writeString($piece["id"]);
            $writer->writeUnsignedInt($piece["type"]);
            $writer->writeUuid($piece["packId"]);
            $writer->writeBool($piece["default"]);
            $writer->writeString($piece["productId"]);
        }

        $writer->writeUnsignedVarInt(count($skin->personaTints));

        foreach($skin->personaTints as $tint){
            $writer->writeString($tint["type"]);
            foreach($tint["colors"] as $color){
                $writer->writeUnsignedInt($color, false);
            }
        }

        $writer->writeBool($skin->premium);
        $writer->writeBool($skin->persona);
        $writer->writeBool($skin->capeOnClassicSkin);
        $writer->writeBool($skin->primaryUser);
        $writer->writeBool($skin->overrideAppearance);
        $writer->writeString(match($skin->trusted){
            true => "true",
            false => "false",
            null => "unset"
        });
        $writer->writeString($skin->profileHash);
    }

    public static function read(BinaryReader $reader) : Skin{
        $skin = new Skin($reader->readString(), $reader->readString(), $reader->readUnsignedInt(), $reader->readUnsignedInt(), $reader->readString());
        $animations = $reader->readUnsignedVarInt();

        if($animations > 32){
            throw new UnexpectedValueException("A skin can have at most 32 animations");
        }

        for($i = 0; $i < $animations; ++$i){
            $skin->animations[] = [
                "width" => $reader->readUnsignedInt(),
                "height" => $reader->readUnsignedInt(),
                "data" => $reader->readString(),
                "type" => $reader->readUnsignedVarInt(),
                "frames" => $reader->readFloat(),
                "expression" => $reader->readUnsignedVarInt()
            ];
        }

        $skin->capeWidth = $reader->readUnsignedInt();
        $skin->capeHeight = $reader->readUnsignedInt();
        $skin->capeData = $reader->readString();
        $skin->geometryData = $reader->readString();
        $skin->geometryDataEngineVersion = $reader->readString();
        $skin->animationData = $reader->readString();
        $skin->capeId = $reader->readString();
        $skin->fullId = $reader->readString();
        $skin->armSize = match($reader->readByte()){
            self::ARM_SIZE_SLIM => Skin::ARM_SIZE_SLIM,
            self::ARM_SIZE_WIDE => Skin::ARM_SIZE_WIDE,
            default => throw new UnexpectedValueException("Unknown skin arm size")
        };
        $skin->skinColor = $reader->readUnsignedInt(false);

        $pieces = self::readCount($reader, 23);
        for($i = 0; $i < $pieces; ++$i){
            $skin->personaPieces[] = [
                "id" => $reader->readString(),
                "type" => $reader->readUnsignedInt(),
                "packId" => $reader->readUuid(),
                "default" => $reader->readBool(),
                "productId" => $reader->readString()
            ];
        }

        $tints = self::readCount($reader, 17);
        for($i = 0; $i < $tints; ++$i){
            $skin->personaTints[] = [
                "type" => $reader->readString(),
                "colors" => [$reader->readUnsignedInt(false), $reader->readUnsignedInt(false), $reader->readUnsignedInt(false), $reader->readUnsignedInt(false)]
            ];
        }

        $skin->premium = $reader->readBool();
        $skin->persona = $reader->readBool();
        $skin->capeOnClassicSkin = $reader->readBool();
        $skin->primaryUser = $reader->readBool();
        $skin->overrideAppearance = $reader->readBool();
        $skin->trusted = match(strtolower($reader->readString(5))){
            "true" => true,
            "false" => false,
            "unset" => null,
            default => throw new UnexpectedValueException("Unknown skin trust flag")
        };
        $skin->profileHash = $reader->readString();
        $skin->validate();

        foreach([$skin->resourcePatch, $skin->geometryData] as $json){
            if($json !== "" && !json_validate($json, 64)){
                throw new UnexpectedValueException("Invalid skin geometry or resource patch");
            }
        }

        return $skin;
    }

    private static function readCount(BinaryReader $reader, int $minimumEntrySize) : int{
        $count = $reader->readUnsignedVarInt();

        if($count > intdiv($reader->remaining(), $minimumEntrySize)){
            throw new UnexpectedValueException("Invalid skin entry count");
        }

        return $count;
    }
}