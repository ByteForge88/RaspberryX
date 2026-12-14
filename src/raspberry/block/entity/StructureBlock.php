<?php

declare(strict_types=1);

namespace raspberry\block\entity;

use raspberry\block\BlockIds;
use raspberry\block\BlockProperties;

use raspberry\nbt\tag\CompoundTag;

use raspberry\network\mcpe\protocol\types\StructureBlockMode;
use raspberry\network\mcpe\protocol\types\StructureEditorData;
use raspberry\network\mcpe\protocol\types\StructureRedstoneSaveMode;
use raspberry\network\mcpe\protocol\types\StructureSettings;

use raspberry\world\World;

use function strtolower;

class StructureBlock extends BlockEntity{

    public const string ID = "StructureBlock";

    private StructureEditorData $editorData;

    private int $lastTouchedPlayerId = -1;

    private bool $keepStructureVoid = false;

    public function __construct(int $x, int $y, int $z){
        parent::__construct($x, $y, $z);
        $this->editorData = new StructureEditorData();
    }

    public function getSaveId() : string{
        return self::ID;
    }

    public function getEditorData() : StructureEditorData{
        return $this->editorData;
    }

    public function keepsStructureVoid() : bool{
        return $this->keepStructureVoid;
    }

    public function setEditorData(World $world, StructureEditorData $data, bool $keepStructureVoid = false, int $editorId = -1) : bool{
        $x = $this->getX();
        $y = $this->getY();
        $z = $this->getZ();

        if(!$data->isValid() || !$world->isChunkLoaded($x >> 4, $z >> 4)){
            return false;
        }

        $block = $world->getBlock($x, $y, $z);
        $current = $world->getBlockEntity($x, $y, $z);

        if($block->getName() !== BlockIds::STRUCTURE_BLOCK || ($current !== null && $current !== $this)){
            return false;
        }

        $this->editorData = $data;
        $this->keepStructureVoid = $keepStructureVoid;
        $this->lastTouchedPlayerId = $editorId;
        $this->setChanged();

        $mode = strtolower($data->mode->name);

        if($block->getProperty(BlockProperties::STRUCTURE_BLOCK_TYPE) !== $mode){
            $world->setBlock($x, $y, $z, $block->withProperty(BlockProperties::STRUCTURE_BLOCK_TYPE, $mode));
        }

        if($current === null){
            $world->addBlockEntity($this);
        }else{
            $world->sendBlockEntity($this);
        }

        return true;
    }

    public function readData(CompoundTag $nbt) : void{
        $this->lastTouchedPlayerId = $nbt->getLong("lastTouchedPlayerId", -1);
        $this->keepStructureVoid = $nbt->getByte("keepStructureVoid", 0) !== 0;
        $this->editorData = new StructureEditorData(
            $nbt->getString("structureName", ""),
            $nbt->getString("filteredStructureName"),
            $nbt->getString("dataField", ""),
            $nbt->getByte("includePlayers", 0) !== 0,
            $nbt->getByte("showBoundingBox", 1) !== 0,
            StructureBlockMode::tryFrom($nbt->getInt("data", 1)) ?? StructureBlockMode::SAVE,
            new StructureSettings(
                ignoreEntities: $nbt->getByte("ignoreEntities", 0) !== 0,
                ignoreBlocks: $nbt->getByte("removeBlocks", 0) !== 0,
                size: [$nbt->getInt("xStructureSize", 5), $nbt->getInt("yStructureSize", 5), $nbt->getInt("zStructureSize", 5)],
                offset: [$nbt->getInt("xStructureOffset", 0), $nbt->getInt("yStructureOffset", -1), $nbt->getInt("zStructureOffset", 0)],
                lastEditingPlayerId: $this->lastTouchedPlayerId,
                rotation: $nbt->getByte("rotation", 0),
                mirror: $nbt->getByte("mirror", 0),
                animationMode: $nbt->getByte("animationMode", 0),
                animationSeconds: $nbt->getFloat("animationSeconds", 0.0),
                integrity: $nbt->getFloat("integrity", 100.0),
                seed: $nbt->getLong("seed", 0)
            ),
            StructureRedstoneSaveMode::tryFrom($nbt->getInt("redstoneSaveMode", 0)) ?? StructureRedstoneSaveMode::MEMORY
        );
    }

    public function writeData(CompoundTag $nbt) : void{
        $data = $this->editorData;
        $settings = $data->settings;
        $nbt->setInt("BlockEntityVersion", 0)
            ->setString("structureName", $data->name)
            ->setString("dataField", $data->dataField)
            ->setInt("data", $data->mode->value)
            ->setByte("includePlayers", (int) $data->includePlayers)
            ->setByte("showBoundingBox", (int) $data->showBoundingBox)
            ->setByte("ignoreEntities", (int) $settings->ignoreEntities)
            ->setByte("removeBlocks", (int) $settings->ignoreBlocks)
            ->setByte("keepStructureVoid", (int) $this->keepStructureVoid)
            ->setByte("isPowered", 0)
            ->setLong("lastTouchedPlayerId", $this->lastTouchedPlayerId)
            ->setByte("rotation", $settings->rotation)
            ->setByte("mirror", $settings->mirror)
            ->setByte("animationMode", $settings->animationMode)
            ->setFloat("animationSeconds", $settings->animationSeconds)
            ->setFloat("integrity", $settings->integrity)
            ->setLong("seed", $settings->seed)
            ->setInt("redstoneSaveMode", $data->redstoneSaveMode->value);

        foreach(["x", "y", "z"] as $axis => $name){
            $nbt->setInt($name . "StructureSize", $settings->size[$axis]);
            $nbt->setInt($name . "StructureOffset", $settings->offset[$axis]);
        }

        if($data->filteredName !== null){
            $nbt->setString("filteredStructureName", $data->filteredName);
        }
    }
}