<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

use raspberry\network\encoding\BinaryReader;
use raspberry\network\encoding\BinaryWriter;

use UnexpectedValueException;

use function abs;
use function is_finite;
use function is_int;
use function strlen;

final readonly class StructureEditorData{

    private const int MAX_TEXT_BYTES = 256;

    public string $name;

    public ?string $filteredName;

    public string $dataField;

    public bool $includePlayers;

    public bool $showBoundingBox;

    public StructureBlockMode $mode;

    public StructureSettings $settings;

    public StructureRedstoneSaveMode $redstoneSaveMode;

    public function __construct(string $name = "", ?string $filteredName = null, string $dataField = "", bool $includePlayers = false,
        bool $showBoundingBox = true, StructureBlockMode $mode = StructureBlockMode::SAVE, ?StructureSettings $settings = null,
        StructureRedstoneSaveMode $redstoneSaveMode = StructureRedstoneSaveMode::MEMORY){
        $this->name = $name;
        $this->filteredName = $filteredName;
        $this->dataField = $dataField;
        $this->includePlayers = $includePlayers;
        $this->showBoundingBox = $showBoundingBox;
        $this->mode = $mode;
        $this->settings = $settings ?? new StructureSettings(size: [5, 5, 5], offset: [0, -1, 0], integrity: 100.0);
        $this->redstoneSaveMode = $redstoneSaveMode;
    }

    public function isValid() : bool{
        $settings = $this->settings;

        if($this->mode === StructureBlockMode::INVALID || strlen($this->name) > self::MAX_TEXT_BYTES ||
            strlen($this->filteredName ?? "") > self::MAX_TEXT_BYTES || strlen($this->dataField) > self::MAX_TEXT_BYTES ||
            !is_finite($settings->integrity) || $settings->integrity < 0.0 || $settings->integrity > 100.0 ||
            !is_finite($settings->animationSeconds) || $settings->animationSeconds < 0.0 ||
            $settings->animationMode < 0 || $settings->animationMode > 2 || $settings->rotation < 0 || $settings->rotation > 3 ||
            $settings->mirror < 0 || $settings->mirror > 3 || $settings->seed < 0 || $settings->seed > 0xffffffff){
            return false;
        }

        foreach([64, 384, 64] as $axis => $limit){
            $size = $settings->size[$axis] ?? null;
            $offset = $settings->offset[$axis] ?? null;

            if(!is_int($size) || $size < 0 || $size > $limit || !is_int($offset) || abs($offset) > $limit){
                return false;
            }
        }

        return true;
    }

    public static function read(BinaryReader $reader) : self{
        return new self(
            $reader->readString(self::MAX_TEXT_BYTES),
            $reader->readBool() ? $reader->readString(self::MAX_TEXT_BYTES) : null,
            $reader->readString(self::MAX_TEXT_BYTES),
            $reader->readBool(),
            $reader->readBool(),
            StructureBlockMode::tryFrom($reader->readVarInt()) ?? throw new UnexpectedValueException("Invalid structure block mode"),
            StructureSettings::read($reader),
            StructureRedstoneSaveMode::tryFrom($reader->readByte()) ?? throw new UnexpectedValueException("Invalid structure redstone save mode")
        );
    }

    public function write(BinaryWriter $writer) : void{
        $writer->writeString($this->name, self::MAX_TEXT_BYTES);
        $writer->writeBool($this->filteredName !== null);

        if($this->filteredName !== null){
            $writer->writeString($this->filteredName, self::MAX_TEXT_BYTES);
        }

        $writer->writeString($this->dataField, self::MAX_TEXT_BYTES);
        $writer->writeBool($this->includePlayers);
        $writer->writeBool($this->showBoundingBox);
        $writer->writeVarInt($this->mode->value);
        $this->settings->write($writer);
        $writer->writeByte($this->redstoneSaveMode->value);
    }
}