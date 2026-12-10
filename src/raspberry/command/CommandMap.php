<?php

declare(strict_types=1);

namespace raspberry\command;

use raspberry\lang\Translation;

use raspberry\player\Player;

use raspberry\plugin\PluginOwned;

use raspberry\Server;

use InvalidArgumentException;

use function array_shift;
use function array_slice;
use function array_unique;
use function count;
use function implode;
use function is_string;
use function ksort;
use function ltrim;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strtolower;
use function trim;

class CommandMap{

    private Server $server;

    private TargetSelector $targetSelector;

    /** @var array<string, Command> */
    private array $commands = [];

    /** @var array<string, Command> */
    private array $known = [];

    public function __construct(Server $server){
        $this->server = $server;
        $this->targetSelector = new TargetSelector($server);
    }

    /**
     * @param string $fallbackPrefix
     * @param Command $command
     * @param string|null $label
     * @return bool
     */
    public function register(string $fallbackPrefix, Command $command, ?string $label = null) : bool{
        $prefix = self::checkPrefix($fallbackPrefix);
        $label = strtolower(trim($label ?? $command->getName()));
        $prefixed = "{$prefix}:{$label}";

        if($label === "" || isset($this->known[$prefixed])){
            throw new InvalidArgumentException("A command named \"{$prefixed}\" is already registered");
        }

        $free = !isset($this->known[$label]);
        $command->register($free ? $label : $prefixed);

        $permissions = $command->getPermissions();

        foreach($command->getParameterBuilders() as $builder){
            if(($permission = $builder->getPermission()) !== null){
                $permissions[] = $permission;
            }
        }

        $permissionManager = $this->server->getPermissionManager();

        foreach(array_unique($permissions) as $permission){
            if(!$permissionManager->isDeclared($permission)){
                $this->server->getLogger()->error("Command /{$prefixed} uses undefined permission \"{$permission}\". Check the permission name and its declaration.");
            }
        }

        $this->commands[$command->getLabel()] = $command;
        $this->known[$prefixed] = $command;

        if($free){
            $this->known[$label] = $command;
        }

        foreach($command->getAliases() as $alias){
            $this->known["{$prefix}:{$alias}"] ??= $command;
            $this->known[$alias] ??= $command;
        }

        ksort($this->commands);
        $this->server->updateCommands();

        return $free;
    }

    /**
     * @param array<int|string, Command> $commands
     */
    public function registerAll(string $fallbackPrefix, array $commands) : void{
        foreach($commands as $label => $command){
            $this->register($fallbackPrefix, $command, is_string($label) ? $label : null);
        }
    }

    public function unregister(Command $command) : void{
        if(($this->commands[$command->getLabel()] ?? null) === $command){
            unset($this->commands[$command->getLabel()]);
        }

        foreach($this->known as $name => $known){
            if($known === $command){
                unset($this->known[$name]);
            }
        }

        $command->unregister();
        $this->server->updateCommands();
    }

    public function getCommand(string $name) : ?Command{
        return $this->known[strtolower($name)] ?? null;
    }

    /**
     * @return array<string, Command>
     */
    public function getCommands() : array{
        return $this->commands;
    }

    /** @return array<string, Command> commands including aliases and fallback labels */
    public function getKnownCommands() : array{
        return $this->known;
    }

    /**
     * Runs a command line like "gamemode creative Steve", with or without the slash, and gives back
     * what it said. Nothing is sent yet, Server::dispatchCommand() does that.
     */
    public function dispatch(CommandSender $sender, string $commandLine) : CommandFeedback{
        $feedback = new CommandFeedback();
        $words = CommandWords::split(ltrim(trim($commandLine), "/"));
        $label = array_shift($words);

        if($label === null){
            return $feedback;
        }

        $command = $this->getCommand($label);

        if($command instanceof PluginOwned && !$command->getOwningPlugin()->isEnabled()){
            $command = null;
        }

        if($command === null){
            $feedback->add(new Translation("commands.generic.unknown", [$label]), false);
            return $feedback;
        }

        if(!$command->canUse($sender)){
            $command->addPermissionDeniedFeedback($feedback);
            return $feedback;
        }

        try{
            $command->run($sender, strtolower($label), $words, $feedback);
        }catch(InvalidCommandSyntaxException $exception){
            $feedback->add(new Translation("commands.generic.syntax", self::syntaxErrorParts($label, $words, $exception->getWord())), false);
        }catch(CommandException $exception){
            $feedback->add($exception->getTranslation() ?? $exception->getMessage(), false);
        }

        return $feedback;
    }

    /**
     * @return list<Player>
     * @throws CommandException
     */
    public function selectPlayers(CommandSender $sender, string $target) : array{
        if($target === "*"){
            return $this->server->getInGamePlayers();
        }

        if(str_starts_with($target, "@")){
            try{
                return $this->targetSelector->select($sender, $target);
            }catch(InvalidCommandSyntaxException){
                throw new CommandException("commands.generic.noTargetMatch");
            }
        }

        $player = $this->server->getPlayerByPrefix($target);

        return $player === null ? [] : [$player];
    }

    private static function checkPrefix(string $prefix) : string{
        $prefix = str_replace(" ", "_", strtolower(trim($prefix)));

        if($prefix === "" || str_contains($prefix, ":")){
            throw new InvalidArgumentException("Invalid command prefix \"{$prefix}\": it cannot be empty or contain a colon");
        }

        return $prefix;
    }

    /**
     * @param list<string> $words
     *
     * @return list<string>
     */
    private static function syntaxErrorParts(string $label, array $words, int $wrong) : array{
        if($wrong < 0 || $wrong > count($words)){
            $wrong = count($words);
        }

        $before = implode(" ", [$label, ...array_slice($words, 0, $wrong)]) . " ";
        $after = array_slice($words, $wrong + 1);

        return [
            $before,
            $words[$wrong] ?? "",
            $after === [] ? "" : " " . implode(" ", $after)
        ];
    }
}