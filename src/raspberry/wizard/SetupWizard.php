<?php

declare(strict_types=1);

namespace raspberry\wizard;

use raspberry\lang\Language;

use raspberry\Server;
use raspberry\ServerInfo;

use raspberry\utils\Config;
use raspberry\utils\Logger;

use raspberry\world\WorldManager;

use Closure;

use function array_keys;
use function count;
use function fgets;
use function filter_var;
use function fwrite;
use function in_array;
use function is_file;
use function mb_strtolower;
use function strlen;
use function strtolower;
use function stream_isatty;
use function trim;

class SetupWizard{

    private Language $language;

    private bool $colors = false;

    private readonly string $propertiesPath;

    public function __construct(string $propertiesPath){
        $this->propertiesPath = $propertiesPath;

        $this->language = new Language(Language::FALLBACK);
    }

    /**
     * @return bool false when the license was declined
     */
    public function run() : bool{
        if(is_file($this->propertiesPath)){
            return true;
        }

        $values = Server::DEFAULT_PROPERTIES;

        if(!stream_isatty(STDIN)){
            $this->save($values);
            $this->say($this->language->translate("wizard.skipped", ["file" => "server.properties"]));
            return true;
        }

        $this->colors = Logger::supportsColors();
        $this->say("");
        $this->say($this->color("1;38;2;230;62;109", ServerInfo::NAME . " " . ServerInfo::VERSION));
        $this->say($this->color("90", "----------------------------------------"));

        $values["language"] = $this->askLanguage();
        $this->language = new Language($values["language"]);

        $this->section("wizard.setup");
        $this->say($this->language->translate("wizard.license", ["license" => ServerInfo::LICENSE]));

        $yes = ["y", "yes", $this->language->translate("wizard.yes"), $this->language->translate("wizard.yes.full")];
        $choices = [...$yes, "n", "no", $this->language->translate("wizard.no.full")];
        $answer = $this->ask("wizard.license.prompt", $this->language->translate("wizard.yes.full"), static fn(string $value) : bool => in_array(mb_strtolower($value, "UTF-8"), $choices, true), eofDefault: "n");

        if(!in_array(mb_strtolower($answer, "UTF-8"), $yes, true)){
            $this->say($this->language->translate("wizard.license.declined"));
            return false;
        }

        $this->say("");
        $this->say("  1) " . $this->language->translate("wizard.mode.guided"));
        $this->say("  2) " . $this->language->translate("wizard.mode.defaults"));
        $mode = $this->ask("wizard.mode.prompt", "1", static fn(string $value) : bool => in_array(strtolower($value), ["1", "2", "skip"], true));

        if($mode === "1"){
            $this->section("wizard.settings.server");
            $values["server-name"] = $this->ask("wizard.server.name", (string) $values["server-name"], static fn(string $value) : bool => strlen($value) <= 64);
            $values["server-port"] = $this->askNumber("wizard.server.port", (int) $values["server-port"], 1, 65535);
            $values["max-players"] = $this->askNumber("wizard.max.players", (int) $values["max-players"], 1, 1000);

            $this->section("wizard.settings.world");
            $values["world-name"] = $this->ask("wizard.world.name", (string) $values["world-name"], static fn(string $value) : bool => WorldManager::isValidName($value));
        }

        $this->save($values);

        $this->section("wizard.settings.summary");

        foreach([
            "wizard.server.name" => "server-name",
            "wizard.server.port" => "server-port",
            "wizard.max.players" => "max-players",
            "wizard.world.name" => "world-name",
            "wizard.game.mode" => "gamemode",
            "wizard.difficulty" => "difficulty"
        ] as $label => $name){
            $this->say("  " . $this->language->translate($label) . ": " . $values[$name]);
        }

        $this->say("");
        $this->say($this->language->translate("wizard.done", ["file" => "server.properties"]));
        $this->say("");

        return true;
    }

    private function askLanguage() : string{
        $available = Language::getAvailable();
        $languages = [Language::FALLBACK => $available[Language::FALLBACK], "de_DE" => $available["de_DE"]] + $available;
        $codes = array_keys($languages);

        $this->say($this->language->translate("wizard.language"));

        foreach($codes as $index => $code){
            $this->say("  " . ($index + 1) . ") " . $languages[$code]);
        }

        $choice = $this->ask("wizard.language.prompt", "1", static fn(string $value) : bool => filter_var($value, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1, "max_range" => count($codes)]]) !== false);

        return $codes[(int) $choice - 1];
    }

    private function askNumber(string $key, int $default, int $min, int $max) : int{
        return (int) $this->ask($key, (string) $default, static fn(string $value) : bool => filter_var($value, FILTER_VALIDATE_INT, ["options" => ["min_range" => $min, "max_range" => $max]]) !== false);
    }

    /**
     * @param Closure(string): bool $isValid
     */
    private function ask(string $key, string $default, Closure $isValid, ?string $eofDefault = null) : string{
        while(true){
            fwrite(STDOUT, $this->language->translate($key) . " " . $this->color("90", "[{$default}]") . ": ");
            $line = fgets(STDIN);

            if($line === false){
                $this->say("");
                return $eofDefault ?? $default;
            }

            $value = trim($line);

            if($value === ""){
                return $default;
            }

            if($isValid($value)){
                return $value;
            }

            $this->say($this->color("93", $this->language->translate("wizard.invalid")));
        }
    }

    /**
     * @param array<string, string|int|bool> $values
     */
    private function save(array $values) : void{
        new Config($this->propertiesPath, Config::PROPERTIES, $values);
    }

    private function section(string $key) : void{
        $this->say("");
        $this->say($this->color("1;36", $this->language->translate($key)));
    }

    private function color(string $code, string $text) : string{
        return $this->colors ? "\e[{$code}m{$text}\e[0m" : $text;
    }

    private function say(string $message) : void{
        fwrite(STDOUT, $message . PHP_EOL);
    }
}