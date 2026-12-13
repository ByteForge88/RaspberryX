<?php

declare(strict_types=1);

namespace raspberry\player;

use raspberry\utils\Config;

use Throwable;
use UnexpectedValueException;

use function array_column;
use function inet_ntop;
use function inet_pton;
use function is_array;
use function is_string;
use function mb_strtolower;
use function preg_match;
use function sort;
use function str_starts_with;
use function substr;
use function trim;

class AccessControl{

    public const string BANS = "banned-players";
    public const string IP_BANS = "banned-ips";
    public const string ALLOWLIST = "allowlist";

    private const array DEFAULTS = [
        "enabled" => false,
        self::BANS => [],
        self::IP_BANS => [],
        self::ALLOWLIST => []
    ];

    private Config $config;

    private string $path;

    public function __construct(string $path){
        $this->path = $path;

        $this->reload();
    }

    public function reload() : void{
        $config = new Config($this->path, Config::JSON, self::DEFAULTS);
        $config->getBool("enabled");

        foreach([self::BANS, self::IP_BANS, self::ALLOWLIST] as $list){
            foreach($config->getArray($list) as $entry){
                if(!is_array($entry) || !is_string($entry["name"] ?? null) || !is_string($entry["reason"] ?? null)){
                    throw new UnexpectedValueException("Invalid entry in $list in {$this->path}");
                }
            }
        }

        $this->config = $config;
    }

    public function isEnabled() : bool{
        return $this->config->getBool("enabled");
    }

    public function setEnabled(bool $enabled) : void{
        $this->save("enabled", $enabled);
    }

    private static function nameKey(string $name) : string{
        return "name:" . mb_strtolower($name, "UTF-8");
    }

    public static function normalizeName(string $name) : ?string{
        $name = trim($name);

        if(preg_match('/^[^\p{C}§]{1,64}$/uD', $name) !== 1 || $name[0] === "@"){
            return null;
        }

        return $name;
    }

    public static function normalizeIp(string $ip) : ?string{
        $packed = @inet_pton($ip);

        if($packed === false){
            return null;
        }

        if(str_starts_with($packed, "\0\0\0\0\0\0\0\0\0\0\xff\xff")){
            $packed = substr($packed, 12);
        }

        $ip = inet_ntop($packed);
        return $ip === false ? null : $ip;
    }

    public static function ipFromEndpoint(?string $endpoint) : ?string{
        if($endpoint === null){
            return null;
        }

        if(preg_match('/^(?:\[([^\]]+)\]|([0-9.]+)):[0-9]+$/D', $endpoint, $matches) === 1){
            $endpoint = $matches[1] !== "" ? $matches[1] : $matches[2];
        }

        return self::normalizeIp($endpoint);
    }

    public function getBanReason(string $name, string $xuid, ?string $ip) : ?string{
        $bans = $this->config->getArray(self::BANS);
        $player = $bans["xuid:$xuid"] ?? $bans[self::nameKey($name)] ?? null;
        $address = $ip === null ? null : ($this->config->getArray(self::IP_BANS)[$ip] ?? null);

        return $player["reason"] ?? $address["reason"] ?? null;
    }

    public function isAllowed(string $name, string $xuid) : bool{
        $allowed = $this->config->getArray(self::ALLOWLIST);
        return isset($allowed["xuid:$xuid"]) || isset($allowed[self::nameKey($name)]);
    }

    /** @return list<string> */
    public function getNames(string $list) : array{
        $names = array_column($this->config->getArray($list), "name");
        sort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return $names;
    }

    public function add(string $list, string $name, ?string $xuid, string $reason = "") : void{
        $entries = $this->config->getArray($list);
        $key = $list === self::IP_BANS ? $name : self::nameKey($name);

        if($xuid !== null){
            unset($entries[$key]);
            $key = "xuid:$xuid";
        }

        $entries[$key] = ["name" => $name, "reason" => $reason];
        $this->save($list, $entries);
    }

    public function remove(string $list, string $name, ?string $xuid) : bool{
        $entries = $this->config->getArray($list);
        $keys = $list === self::IP_BANS ? [$name] : [self::nameKey($name)];

        if($xuid !== null){
            $keys[] = "xuid:$xuid";
        }elseif($list !== self::IP_BANS){
            foreach($entries as $key => $entry){
                if(self::nameKey($entry["name"]) === $keys[0]){
                    $keys[] = $key;
                }
            }
        }

        $changed = false;

        foreach($keys as $key){
            if(isset($entries[$key])){
                unset($entries[$key]);
                $changed = true;
            }
        }

        if($changed){
            $this->save($list, $entries);
        }

        return $changed;
    }

    private function save(string $key, bool|array $value) : void{
        $previous = $this->config->get($key);
        $this->config->set($key, $value);

        try{
            $this->config->save();
        }catch(Throwable $error){
            $this->config->set($key, $previous);
            throw $error;
        }
    }
}