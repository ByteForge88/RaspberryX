<?php

declare(strict_types=1);

namespace raspberry\utils;

use raspberry\player\Player;

use raspberry\Server;
use raspberry\ServerInfo;

use Psr\Http\Message\ResponseInterface;

use React\Http\Browser;
use React\Promise\PromiseInterface;

use Throwable;
use UnexpectedValueException;

use function array_is_list;
use function is_array;
use function is_string;
use function json_decode;
use function preg_match;
use function rawurlencode;
use function strtolower;
use function version_compare;

/**
 * @internal
 */
class UpdateChecker{

    private const string RELEASES_API = "https://api.github.com/repos/ByteForge88/RaspberryX/releases?per_page=100";
    private const string RELEASES_URL = "https://github.com/ByteForge88/RaspberryX/releases/tag/";

    private Server $server;

    private ?Browser $browser;

    /** @var PromiseInterface<ResponseInterface>|null */
    private ?PromiseInterface $pending = null;

    private bool $checked = false;

    private ?string $notice = null;

    public function __construct(Server $server, ?Browser $browser = null){
        $this->server = $server;
        $this->browser = $browser;
    }

    public function check() : void{
        if($this->checked){
            return;
        }

        $this->checked = true;

        try{
            $this->browser ??= new Browser()->withTimeout(5.0)->withFollowRedirects(false)->withResponseBuffer(2 * 1024 * 1024);
            $request = $this->browser->get(self::RELEASES_API, [
                "Accept" => "application/vnd.github+json",
                "User-Agent" => ServerInfo::NAME . "/" . ServerInfo::VERSION
            ]);
        }catch(Throwable $error){
            $this->server->getLogger()->debug("Update check failed: " . $error->getMessage());
            return;
        }

        $this->pending = $request;
        $request->then(function(ResponseInterface $response) use ($request) : void{
            if($this->pending === $request){
                $this->handleResponse($response);
                $this->pending = null;
            }
        })->catch(function(Throwable $error) use ($request) : void{
            if($this->pending === $request){
                $this->pending = null;
                $this->server->getLogger()->debug("Update check failed: " . $error->getMessage());
            }
        });
    }

    public function cancel() : void{
        $request = $this->pending;
        $this->pending = null;
        $request?->cancel();
    }

    public function notifyPlayer(Player $player) : void{
        if($this->notice !== null){
            $player->sendMessage(TextFormat::YELLOW . $this->notice);
        }
    }

    private function handleResponse(ResponseInterface $response) : void{
        if($response->getStatusCode() !== 200){
            throw new UnexpectedValueException("GitHub returned HTTP " . $response->getStatusCode());
        }

        $releases = json_decode((string) $response->getBody(), true, 32, JSON_THROW_ON_ERROR);

        if(!is_array($releases) || !array_is_list($releases)){
            throw new UnexpectedValueException("GitHub returned an invalid release list");
        }

        $current = ServerInfo::VERSION;
        $latestVersion = $current;
        $latestTag = null;

        foreach($releases as $release){
            if(!is_array($release) || ($release["draft"] ?? true) !== false){
                continue;
            }

            $tag = $release["tag_name"] ?? null;

            if(!is_string($tag) ||
                preg_match('/\Av?([0-9]+\.[0-9]+\.[0-9]+(?:-(?:dev|alpha|beta|rc)(?:[.-]?[0-9]+)?)?)(?:\+[0-9A-Za-z.-]+)?\z/i', $tag, $matches) !== 1){
                continue;
            }

            $version = $matches[1];

            if(version_compare(strtolower($version), strtolower($latestVersion), ">")){
                $latestVersion = $version;
                $latestTag = $tag;
            }
        }

        if($latestTag === null){
            return;
        }

        $this->notice = $this->server->getLanguage()->translate("server.update.available", [
            "latest" => $latestVersion,
            "current" => $current,
            "url" => self::RELEASES_URL . rawurlencode($latestTag)
        ]);

        $this->server->getLogger()->notice($this->notice);
        $this->server->broadcastMessage(TextFormat::YELLOW . $this->notice);
    }
}