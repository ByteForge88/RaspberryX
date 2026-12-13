<?php

declare(strict_types=1);

namespace raspberry\event\player;

use raspberry\network\mcpe\resourcepack\ResourcePack;

use raspberry\player\Player;

class PlayerResourcePackSettingChangeEvent extends PlayerEvent{

    private ResourcePack $pack;
    private string $settingName;

    /**
     * @var float|bool|string|list<string>
     */
    private float|bool|string|array $value;

    /**
     * @param float|bool|string|list<string> $value
     */
    public function __construct(Player $player, ResourcePack $pack, string $settingName, float|bool|string|array $value){
        $this->player = $player;
        $this->pack = $pack;
        $this->settingName = $settingName;
        $this->value = $value;
    }

    public function getPack() : ResourcePack{
        return $this->pack;
    }

    public function getSettingName() : string{
        return $this->settingName;
    }

    /**
     * @return float|bool|string|list<string>
     */
    public function getValue() : float|bool|string|array{
        return $this->value;
    }
}