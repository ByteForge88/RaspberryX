<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use raspberry\network\mcpe\protocol\types\AttributeLayerOperation;
use raspberry\network\mcpe\protocol\types\EnvironmentAttribute;
use raspberry\network\mcpe\protocol\types\EnvironmentAttributeLayer;
use raspberry\network\mcpe\protocol\types\EnvironmentAttributeLayerSettings;

use raspberry\world\Dimension;

use InvalidArgumentException;
use UnexpectedValueException;

use function count;
use function is_string;
use function strlen;

final readonly class ClientboundAttributeLayerSyncPacket implements Packet{

    private AttributeLayerOperation $operation;
    private string $layerName;
    private Dimension $dimension;
    private ?EnvironmentAttributeLayerSettings $settings;

    /**
     * @var list<EnvironmentAttributeLayer|EnvironmentAttribute|string>
     */
    private array $entries;

    /**
     * @param list<EnvironmentAttributeLayer|EnvironmentAttribute|string> $entries
     */
    public function __construct(AttributeLayerOperation $operation = AttributeLayerOperation::UPDATE_LAYERS, array $entries = [], string $layerName = "", Dimension $dimension = Dimension::OVERWORLD, ?EnvironmentAttributeLayerSettings $settings = null){
        $limit = match($operation){
            AttributeLayerOperation::UPDATE_LAYERS => 512,
            AttributeLayerOperation::UPDATE_SETTINGS => 0,
            default => EnvironmentAttributeLayer::MAX_ATTRIBUTES
        };

        if(count($entries) > $limit || ($operation === AttributeLayerOperation::UPDATE_SETTINGS) !== ($settings !== null) ||
            ($operation !== AttributeLayerOperation::UPDATE_LAYERS && ($layerName === "" || strlen($layerName) > 128))){
            throw new InvalidArgumentException("Invalid environment attribute layer update");
        }

        foreach($entries as $entry){
            $valid = match($operation){
                AttributeLayerOperation::UPDATE_LAYERS => $entry instanceof EnvironmentAttributeLayer,
                AttributeLayerOperation::UPDATE_ENVIRONMENT => $entry instanceof EnvironmentAttribute,
                AttributeLayerOperation::REMOVE_ENVIRONMENT => is_string($entry) && $entry !== "" && strlen($entry) <= 128,
                AttributeLayerOperation::UPDATE_SETTINGS => false
            };

            if(!$valid){
                throw new InvalidArgumentException("Invalid environment attribute layer entry");
            }
        }

        $this->operation = $operation;
        $this->entries = $entries;
        $this->layerName = $layerName;
        $this->dimension = $dimension;
        $this->settings = $settings;
    }

    public static function updateLayers(EnvironmentAttributeLayer ...$layers) : self{
        return new self(AttributeLayerOperation::UPDATE_LAYERS, $layers);
    }

    public static function updateSettings(string $layerName, Dimension $dimension, EnvironmentAttributeLayerSettings $settings) : self{
        return new self(AttributeLayerOperation::UPDATE_SETTINGS, [], $layerName, $dimension, $settings);
    }

    public static function updateEnvironment(string $layerName, Dimension $dimension, EnvironmentAttribute ...$attributes) : self{
        return new self(AttributeLayerOperation::UPDATE_ENVIRONMENT, $attributes, $layerName, $dimension);
    }

    public static function removeEnvironment(string $layerName, Dimension $dimension, string ...$attributes) : self{
        return new self(AttributeLayerOperation::REMOVE_ENVIRONMENT, $attributes, $layerName, $dimension);
    }

    public static function getPacketId() : int{
        return ProtocolPacketIds::CLIENTBOUND_ATTRIBUTE_LAYER_SYNC_PACKET;
    }

    public function encodePayload(BinaryWriter $writer) : void{
        $writer->writeUnsignedVarInt($this->operation->value);

        if($this->operation !== AttributeLayerOperation::UPDATE_LAYERS){
            $writer->writeString($this->layerName, 128);
            $writer->writeVarInt($this->dimension->value);
        }

        if($this->settings !== null){
            $this->settings->write($writer);
            return;
        }

        $writer->writeUnsignedVarInt(count($this->entries));

        foreach($this->entries as $entry){
            if($this->operation === AttributeLayerOperation::REMOVE_ENVIRONMENT){
                $writer->writeString($entry, 128);
            }else{
                $entry->write($writer);
            }
        }
    }

    public function decodePayload(BinaryReader $reader) : void{
        throw new UnexpectedValueException("ClientboundAttributeLayerSyncPacket is server-to-client only");
    }
}