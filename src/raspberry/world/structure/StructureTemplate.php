<?php

declare(strict_types=1);

namespace raspberry\world\structure;

use raspberry\nbt\NbtSerializer;
use raspberry\nbt\tag\CompoundTag;
use raspberry\nbt\tag\IntArrayTag;
use raspberry\nbt\tag\ListTag;
use raspberry\nbt\tag\Tag;

use raspberry\network\mcpe\protocol\PacketBatch;

use InvalidArgumentException;

use function strlen;

final readonly class StructureTemplate{

    // Leave room for the packet header, operation and up to 256 bytes of structure name.
    public const int MAX_BYTES = PacketBatch::MAX_PACKET_BYTES - 272;

    private string $networkData;

    public function __construct(CompoundTag $data){
        $size = $data->getListTag("size");

        if($data->getInt("compression", 0) !== 0 || $data->getCompoundTag("structure") === null ||
            $size?->getTagType() !== Tag::TAG_INT || $size->count() !== 3){
            throw new InvalidArgumentException("Invalid or compressed structure template");
        }

        $version = $data->getInt("format_version");

        if($version === 1){
            $data = self::convertLegacyData($data);
        }elseif($version !== 2){
            throw new InvalidArgumentException("Unsupported structure template version");
        }

        $networkData = NbtSerializer::network()->write($data);

        if(strlen($networkData) > self::MAX_BYTES){
            throw new InvalidArgumentException("Structure template exceeds the maximum packet size");
        }

        $this->networkData = $networkData;
    }

    public static function fromFileData(string $data) : self{
        return new self(NbtSerializer::littleEndian()->read($data));
    }

    public function getNetworkData() : string{
        return $this->networkData;
    }

    private static function convertLegacyData(CompoundTag $data) : CompoundTag{
        $structure = $data->getCompoundTag("structure");
        $legacyLayers = $structure?->getListTag("block_indices");

        if($structure === null || $legacyLayers === null){
            throw new InvalidArgumentException("Structure template has no block indices");
        }

        $layers = new ListTag([], Tag::TAG_INT_ARRAY);

        foreach($legacyLayers->getValue() as $layer){
            if(!$layer instanceof ListTag || $layer->getTagType() !== Tag::TAG_INT){
                throw new InvalidArgumentException("Invalid structure block index layer");
            }

            $values = [];

            foreach($layer->getValue() as $index){
                $values[] = $index->getValue();
            }

            $layers->push(new IntArrayTag($values));
        }

        $structure = (clone $structure)->setTag("block_indices", $layers);
        return (clone $data)->setInt("compression", 0)->setInt("format_version", 2)->setTag("structure", $structure);
    }
}