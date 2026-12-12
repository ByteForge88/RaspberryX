<?php

declare(strict_types=1);

namespace raspberry\permission;

use raspberry\utils\Config;

use function array_search;
use function is_string;
use function mb_strtolower;
use function str_starts_with;

class OperatorList{

    private const string PENDING = "name:";

    private Config $config;

    public function __construct(string $path){
        $this->config = new Config($path, Config::JSON);
    }

    public function isOperator(string $xuid) : bool{
        return $xuid !== "" && !str_starts_with($xuid, self::PENDING) && $this->config->has($xuid);
    }

    public function add(string $xuid, string $name) : void{
        $this->config->set($xuid, $name);
        $this->config->remove(self::pendingKey($name));
        $this->config->save();
    }

    public function remove(string $xuid) : void{
        $this->config->remove($xuid);
        $this->config->save();
    }

    public function isPending(string $name) : bool{
        return $this->config->has(self::pendingKey($name));
    }

    public function addPending(string $name) : void{
        $this->config->set(self::pendingKey($name), $name);
        $this->config->save();
    }

    public function removePending(string $name) : bool{
        if(!$this->isPending($name)){
            return false;
        }

        $this->config->remove(self::pendingKey($name));
        $this->config->save();
        return true;
    }

    private static function pendingKey(string $name) : string{
        return self::PENDING . mb_strtolower($name, "UTF-8");
    }

    /**
     * Finds an operator's XUID by the name saved with it, ignoring case.
     */
    public function getXuidByName(string $name) : ?string{
        $names = [];

        foreach($this->getAll() as $xuid => $operatorName){
            $names[$xuid] = mb_strtolower($operatorName, "UTF-8");
        }

        $xuid = array_search(mb_strtolower($name, "UTF-8"), $names, true);

        return $xuid === false ? null : (string) $xuid;
    }

    /**
     * @return array<string, string> XUID => last known name
     */
    public function getAll() : array{
        $operators = [];

        foreach($this->config->getAll() as $xuid => $name){
            if(!str_starts_with((string) $xuid, self::PENDING)){
                $operators[(string) $xuid] = is_string($name) ? $name : "";
            }
        }

        return $operators;
    }
}