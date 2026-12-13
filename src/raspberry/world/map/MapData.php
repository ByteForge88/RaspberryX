<?php

declare(strict_types=1);

namespace raspberry\world\map;

use raspberry\item\Item;
use raspberry\item\ItemIds;

use raspberry\network\mcpe\protocol\ClientboundMapItemDataPacket;

use raspberry\world\Dimension;

use InvalidArgumentException;

use function array_keys;
use function array_values;
use function str_repeat;
use function strlen;

class MapData{

    public const int SIZE = ClientboundMapItemDataPacket::SIZE;
    public const int PIXELS_LENGTH = self::SIZE * self::SIZE * 4;
    public const int MAX_SCALE = 4;

    private int $revision = 0;

    private string $pixels;

    public readonly int $id;

    public readonly string $worldName;

    public readonly Dimension $dimension;

    public readonly int $centerX;

    public readonly int $centerZ;

    public readonly int $scale;

    public readonly bool $locked;

    /**
     * @internal
     */
    public function __construct(int $id, string $worldName, Dimension $dimension, int $centerX, int $centerZ, int $scale, bool $locked, ?string $pixels = null){
        $this->id = $id;
        $this->worldName = $worldName;
        $this->dimension = $dimension;
        $this->centerX = $centerX;
        $this->centerZ = $centerZ;
        $this->scale = $scale;
        $this->locked = $locked;

        if($scale < 0 || $scale > self::MAX_SCALE || ($pixels !== null && strlen($pixels) !== self::PIXELS_LENGTH)){
            throw new InvalidArgumentException("Invalid map data");
        }

        $this->pixels = $pixels ?? str_repeat("\x00", self::PIXELS_LENGTH);
    }

    public function getRevision() : int{
        return $this->revision;
    }

    /** Four bytes per pixel in BGRA order, from the top left across each row. */
    public function getPixels() : string{
        return $this->pixels;
    }

    public function setPixels(string $pixels) : void{
        if(strlen($pixels) !== self::PIXELS_LENGTH){
            throw new InvalidArgumentException("A map texture must contain " . self::PIXELS_LENGTH . " bytes");
        }

        if($pixels !== $this->pixels){
            $this->pixels = $pixels;
            ++$this->revision;
        }
    }

    public function getItem(bool $locator = false) : Item{
        $item = new Item(ItemIds::FILLED_MAP);
        $item->getExtraTags()
            ->setLong("map_uuid", $this->id)
            ->setByte("map_display_players", (int) $locator)
            ->setInt("map_name_index", $this->id);
        return $item;
    }

    public static function getIdFromItem(Item $item) : ?int{
        return $item->getId() === ItemIds::FILLED_MAP ? $item->getExtraTags()->getLong("map_uuid") : null;
    }

    /**
     * @internal
     *
     * @param array<int, array{int, int, int, int, string, int}> $decorations keyed by actor ID
     */
    public function createPacket(bool $texture, array $decorations) : ClientboundMapItemDataPacket{
        $packet = new ClientboundMapItemDataPacket();
        $packet->mapId = $this->id;
        $packet->dimension = $this->dimension->value;
        $packet->locked = $this->locked;
        $packet->x = $this->centerX;
        $packet->y = 0;
        $packet->z = $this->centerZ;
        $packet->scale = $this->scale;
        $packet->includedMaps = [$this->id];
        $packet->pixels = $texture ? $this->pixels : null;
        $packet->trackedObjects = array_keys($decorations);
        $packet->decorations = array_values($decorations);
        return $packet;
    }
}