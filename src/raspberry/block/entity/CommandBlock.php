<?php

declare(strict_types=1);

namespace raspberry\block\entity;

use raspberry\block\BlockProperties;

use raspberry\nbt\tag\CompoundTag;
use raspberry\nbt\tag\ListTag;
use raspberry\nbt\tag\Tag;

use raspberry\Server;

use raspberry\world\World;

class CommandBlock extends BlockEntity{

    public const string ID = "CommandBlock";

    private CommandBlockSettings $settings;

    /** @var array<string, Tag> */
    private array $executionData = [];

    public function __construct(int $x, int $y, int $z){
        parent::__construct($x, $y, $z);
        $this->settings = new CommandBlockSettings();
    }

    public function getSaveId() : string{
        return self::ID;
    }

    public function getSettings(World $world) : CommandBlockSettings{
        $state = $world->getBlock($this->getX(), $this->getY(), $this->getZ());
        $data = $this->settings;

        return new CommandBlockSettings(CommandBlockMode::fromBlockName($state->getName()) ?? $data->mode, $data->needsRedstone,
            $state->getProperties()[BlockProperties::CONDITIONAL_BIT] ?? $data->conditional, $data->command, $data->name, $data->filteredName,
            $data->trackOutput, $data->tickDelay, $data->executeOnFirstTick);
    }

    public function setSettings(World $world, CommandBlockSettings $settings) : bool{
        $x = $this->getX();
        $y = $this->getY();
        $z = $this->getZ();

        if(!$settings->isValid() || !$world->isChunkLoaded($x >> 4, $z >> 4)){
            return false;
        }

        $state = $world->getBlock($x, $y, $z);
        $current = $world->getBlockEntity($x, $y, $z);

        if(CommandBlockMode::fromBlockName($state->getName()) === null || ($current !== null && $current !== $this)){
            return false;
        }

        $properties = $state->getProperties();
        $properties[BlockProperties::CONDITIONAL_BIT] = $settings->conditional;
        $updated = Server::getInstance()->getBlockStateRegistry()->get($settings->mode->getBlockName(), $properties);

        $this->settings = $settings;
        $this->setChanged();

        if(!$state->equals($updated)){
            $world->setBlock($x, $y, $z, $updated);
        }

        if($current === null){
            $world->addBlockEntity($this);
        }else{
            $world->sendBlockEntity($this);
        }

        return true;
    }

    public function readData(CompoundTag $nbt) : void{
        $this->settings = new CommandBlockSettings(
            needsRedstone: $nbt->getByte("auto", 0) === 0,
            conditional: $nbt->getByte("conditionalMode", 0) !== 0,
            command: $nbt->getString("Command", ""),
            name: $nbt->getString("CustomName", ""),
            filteredName: $nbt->getString("FilteredCustomName", ""),
            trackOutput: $nbt->getByte("TrackOutput", 1) !== 0,
            tickDelay: $nbt->getInt("TickDelay", 0),
            executeOnFirstTick: $nbt->getByte("ExecuteOnFirstTick", 0) !== 0
        );

        $this->executionData = [];

        foreach(["LastExecution", "LastOutput", "LastOutputIsRawMessage", "LastOutputParams", "SuccessCount", "powered",
            "conditionMet", "LPCommandMode", "LPCondionalMode", "LPRedstoneMode", "Version"] as $name){
            $tag = $nbt->getTag($name);

            if($tag !== null){
                $this->executionData[$name] = $tag;
            }
        }
    }

    public function writeData(CompoundTag $nbt) : void{
        $data = $this->settings;
        $nbt->setInt("BlockEntityVersion", 0)
            ->setInt("Version", 57)
            ->setString("Command", $data->command)
            ->setString("CustomName", $data->name)
            ->setByte("auto", (int) !$data->needsRedstone)
            ->setByte("conditionalMode", (int) $data->conditional)
            ->setByte("TrackOutput", (int) $data->trackOutput)
            ->setInt("TickDelay", $data->tickDelay)
            ->setByte("ExecuteOnFirstTick", (int) $data->executeOnFirstTick)
            ->setLong("LastExecution", 0)
            ->setString("LastOutput", "")
            ->setByte("LastOutputIsRawMessage", 0)
            ->setTag("LastOutputParams", new ListTag())
            ->setInt("SuccessCount", 0)
            ->setByte("powered", 0)
            ->setByte("conditionMet", 0)
            ->setInt("LPCommandMode", 0)
            ->setByte("LPCondionalMode", 0)
            ->setByte("LPRedstoneMode", 0);

        if($data->filteredName !== ""){
            $nbt->setString("FilteredCustomName", $data->filteredName);
        }

        foreach($this->executionData as $name => $tag){
            $nbt->setTag($name, $tag);
        }
    }
}