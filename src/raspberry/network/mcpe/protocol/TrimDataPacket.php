<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\item\ItemIds;
use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

use function count;

final readonly class TrimDataPacket implements Packet{

    /**
     * @var list<array{string, string}>
     */
    public array $patterns;

    /**
     * @var list<array{string, string, string}>
     */
    public array $materials;

    /**
     * @param list<array{string, string}> $patterns Item identifier and pattern ID
     * @param list<array{string, string, string}> $materials Material ID, text color and item identifier
     */
    public function __construct(array $patterns = [], array $materials = []){
        $this->patterns = $patterns;
        $this->materials = $materials;
    }

    public static function vanilla() : self{
        return new self([
            [ItemIds::BOLT_ARMOR_TRIM_SMITHING_TEMPLATE, "bolt"],
            [ItemIds::FLOW_ARMOR_TRIM_SMITHING_TEMPLATE, "flow"],
            [ItemIds::HOST_ARMOR_TRIM_SMITHING_TEMPLATE, "host"],
            [ItemIds::SHAPER_ARMOR_TRIM_SMITHING_TEMPLATE, "shaper"],
            [ItemIds::RAISER_ARMOR_TRIM_SMITHING_TEMPLATE, "raiser"],
            [ItemIds::WAYFINDER_ARMOR_TRIM_SMITHING_TEMPLATE, "wayfinder"],
            [ItemIds::TIDE_ARMOR_TRIM_SMITHING_TEMPLATE, "tide"],
            [ItemIds::RIB_ARMOR_TRIM_SMITHING_TEMPLATE, "rib"],
            [ItemIds::EYE_ARMOR_TRIM_SMITHING_TEMPLATE, "eye"],
            [ItemIds::COAST_ARMOR_TRIM_SMITHING_TEMPLATE, "coast"],
            [ItemIds::WILD_ARMOR_TRIM_SMITHING_TEMPLATE, "wild"],
            [ItemIds::SNOUT_ARMOR_TRIM_SMITHING_TEMPLATE, "snout"],
            [ItemIds::SPIRE_ARMOR_TRIM_SMITHING_TEMPLATE, "spire"],
            [ItemIds::VEX_ARMOR_TRIM_SMITHING_TEMPLATE, "vex"],
            [ItemIds::SENTRY_ARMOR_TRIM_SMITHING_TEMPLATE, "sentry"],
            [ItemIds::DUNE_ARMOR_TRIM_SMITHING_TEMPLATE, "dune"],
            [ItemIds::SILENCE_ARMOR_TRIM_SMITHING_TEMPLATE, "silence"],
            [ItemIds::WARD_ARMOR_TRIM_SMITHING_TEMPLATE, "ward"]
        ], [
            ["quartz", "§h", ItemIds::QUARTZ],
            ["iron", "§i", ItemIds::IRON_INGOT],
            ["netherite", "§j", ItemIds::NETHERITE_INGOT],
            ["redstone", "§m", ItemIds::REDSTONE],
            ["copper", "§n", ItemIds::COPPER_INGOT],
            ["gold", "§p", ItemIds::GOLD_INGOT],
            ["emerald", "§q", ItemIds::EMERALD],
            ["diamond", "§s", ItemIds::DIAMOND],
            ["lapis", "§t", ItemIds::LAPIS_LAZULI],
            ["amethyst", "§u", ItemIds::AMETHYST_SHARD],
            ["resin", "§v", ItemIds::RESIN_BRICK]
        ]);
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::TRIM_DATA_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarInt(count($this->patterns));

        foreach($this->patterns as [$item, $pattern]){
            $writer->writeString($item);
            $writer->writeString($pattern);
        }

        $writer->writeUnsignedVarInt(count($this->materials));

        foreach($this->materials as [$material, $color, $item]){
            $writer->writeString($material);
            $writer->writeString($color);
            $writer->writeString($item);
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException("TrimDataPacket is server-to-client only");
    }
}