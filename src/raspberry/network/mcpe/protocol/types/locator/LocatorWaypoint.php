<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types\locator;

use raspberry\math\Vector3;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use raspberry\utils\UUID;

use UnexpectedValueException;

final readonly class LocatorWaypoint{

    private const int POSITION = 0x01;
    private const int VISIBLE = 0x02;
    private const int TEXTURE = 0x04;
    private const int ICON_SIZE = 0x08;
    private const int COLOR = 0x10;
    private const int CLIENT_POSITION = 0x20;

    /**
     * @param array{float, float}|null $iconSize
     */
    public function __construct(
        public UUID $id,
        public LocatorWaypointAction $action,
        public ?bool $visible = null,
        public ?Vector3 $position = null,
        public int $dimension = 0,
        public ?string $texture = null,
        public ?array $iconSize = null,
        public ?int $color = null,
        public ?bool $clientPosition = null,
        public ?int $actorUniqueId = null,
        public ?int $flags = null
    ){}

    public function write(BinaryWriter $writer) : void{
        $writer->writeUuid($this->id);
        $writer->writeUnsignedInt($this->flags ?? (
            ($this->position === null ? 0 : self::POSITION) |
            ($this->visible === null ? 0 : self::VISIBLE) |
            ($this->texture === null ? 0 : self::TEXTURE) |
            ($this->iconSize === null ? 0 : self::ICON_SIZE) |
            ($this->color === null ? 0 : self::COLOR) |
            ($this->clientPosition === null ? 0 : self::CLIENT_POSITION)
        ));

        $writer->writeBool($this->visible !== null);

        if($this->visible !== null){
            $writer->writeBool($this->visible);
        }

        $writer->writeBool($this->position !== null);

        if($this->position !== null){
            $writer->writeFloat($this->position->x);
            $writer->writeFloat($this->position->y);
            $writer->writeFloat($this->position->z);
            $writer->writeVarInt($this->dimension);
        }

        $writer->writeBool($this->texture !== null);

        if($this->texture !== null){
            $writer->writeString($this->texture);
        }

        $writer->writeBool($this->iconSize !== null);

        if($this->iconSize !== null){
            $writer->writeFloat($this->iconSize[0]);
            $writer->writeFloat($this->iconSize[1]);
        }

        $writer->writeBool($this->color !== null);

        if($this->color !== null){
            $writer->writeUnsignedInt($this->color);
        }

        $writer->writeBool($this->clientPosition !== null);

        if($this->clientPosition !== null){
            $writer->writeBool($this->clientPosition);
        }

        $writer->writeBool($this->actorUniqueId !== null);

        if($this->actorUniqueId !== null){
            $writer->writeVarLong($this->actorUniqueId);
        }

        $writer->writeByte($this->action->value);
    }

    public static function read(BinaryReader $reader) : self{
        $id = $reader->readUuid();
        $flags = $reader->readUnsignedInt();
        $visible = $reader->readBool() ? $reader->readBool() : null;
        $position = $reader->readBool() ? new Vector3($reader->readFloat(), $reader->readFloat(), $reader->readFloat()) : null;
        $dimension = $position === null ? 0 : $reader->readVarInt();
        $texture = $reader->readBool() ? $reader->readString() : null;
        $iconSize = $reader->readBool() ? [$reader->readFloat(), $reader->readFloat()] : null;
        $color = $reader->readBool() ? $reader->readUnsignedInt() : null;
        $clientPosition = $reader->readBool() ? $reader->readBool() : null;
        $actorUniqueId = $reader->readBool() ? $reader->readVarLong() : null;
        $action = LocatorWaypointAction::tryFrom($reader->readByte()) ?? throw new UnexpectedValueException("Unknown locator waypoint action");

        return new self($id, $action, $visible, $position, $dimension, $texture, $iconSize, $color, $clientPosition, $actorUniqueId, $flags);
    }
}