<?php

declare(strict_types=1);

namespace raspberry\player;

use raspberry\nbt\NbtException;
use raspberry\nbt\NbtSerializer;
use raspberry\nbt\tag\CompoundTag;

use raspberry\network\mcpe\auth\AuthenticatedLogin;

use raspberry\utils\UUID;

use Ramsey\Uuid\Uuid as RamseyUuid;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

use FilesystemIterator;
use RuntimeException;

use function bin2hex;
use function file_get_contents;
use function filemtime;
use function is_file;
use function mb_strtolower;
use function preg_match;
use function rawurlencode;
use function rename;
use function strlen;
use function strtolower;
use function substr;
use function time;
use function zlib_decode;
use function zlib_encode;

use const ZLIB_ENCODING_DEFLATE;

class PlayerDataStorage{

    private string $path;

    private string $uuidPath;

    private Filesystem $filesystem;

    /** @var array<string, array{string, int, int}>|null */
    private ?array $legacyFiles = null;

    public function __construct(string $path){
        $this->path = $path;
        $this->uuidPath = Path::join($path, "uuid");
        $this->filesystem = new Filesystem();
        $this->filesystem->mkdir($this->uuidPath);
    }

    public function exists(string $name) : bool{
        return $this->findNamedFile($name) !== null;
    }

    public function getKnownXuid(string $name) : ?string{
        $file = $this->findNamedFile($name);

        try{
            $xuid = $file === null ? null : $this->readFile($file, false)?->getString("Xuid");
        }catch(NbtException){
            return null;
        }

        return $xuid !== null && $this->isXuid($xuid) ? $xuid : null;
    }

    public function load(string $name, ?string $xuid = null) : ?CompoundTag{
        if($xuid === null){
            $file = $this->findNamedFile($name);
            return $file === null ? null : $this->readFile($file);
        }

        $data = $this->readFile($this->uuidFilePath($xuid));

        if($data === null){
            $legacy = Path::join($this->path, $xuid . ".dat");
            $file = $this->findLegacyFile($xuid) ?? $legacy;
            $data = $this->readFile($file);

            if($file !== $legacy && $data?->getString("Xuid") !== $xuid){
                $data = $this->readFile($legacy);
            }
        }

        $this->checkOwner($name, $xuid, $data);
        return $data;
    }

    /**
     * @internal
     */
    public function loadBedrockImport(string $worldPath, AuthenticatedLogin $identity) : ?CompoundTag{
        if(!$this->isXuid($identity->xuid)){
            return null;
        }

        $path = Path::join($worldPath, "bedrock-players");
        $data = $this->readFile(Path::join($path, "xuid", $identity->xuid . ".dat"));

        if($data === null && preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $identity->minecraftId) === 1){
            $data = $this->readFile(Path::join($path, "msa", strtolower($identity->minecraftId) . ".dat"));
        }

        $this->checkOwner($identity->username, $identity->xuid, $data);
        return $data;
    }

    public function save(string $name, CompoundTag $data, ?string $xuid = null) : void{
        if($xuid === null){
            $file = $this->findNamedFile($name);
            $existing = $file === null ? null : $this->readFile($file, false);
            $xuid = $existing?->getString("Xuid");

            if($xuid !== null){
                $name = $existing->getString("Name") ?? $name;
            }
        }

        if($xuid === null){
            $file = $this->filePath($name);
        }else{
            $file = $this->uuidFilePath($xuid);
            $this->checkOwner($name, $xuid, $this->readFile($file));
            $data->setString("Name", $name)->setString("Xuid", $xuid);
        }

        $compressed = zlib_encode(NbtSerializer::littleEndian()->write($data), ZLIB_ENCODING_DEFLATE);

        if($compressed === false){
            throw new RuntimeException("Cannot compress the player data of $name");
        }

        $this->filesystem->dumpFile($file, $compressed);

        if($xuid === null){
            $this->legacyFiles = null;
        }
    }

    private function findLegacyFile(string $xuid) : ?string{
        if($this->legacyFiles === null){
            $files = [];

            foreach(new FilesystemIterator($this->path) as $file){
                if(!$file->isFile() || $file->getExtension() !== "dat"){
                    continue;
                }

                $path = $file->getPathname();

                try{
                    $data = $this->readFile($path, false);
                    $owner = $data?->getString("Xuid");
                    $stem = $file->getBasename(".dat");

                    if($this->isXuid($stem) && $owner !== null && $owner !== $stem){
                        continue;
                    }

                    $owner ??= $stem;

                    if($data === null || !$this->isXuid($owner)){
                        continue;
                    }

                    $modified = @filemtime($path) ?: 0;
                    $lastPlayed = $data->getLong("LastPlayed") ?? $modified * 1000;
                }catch(NbtException){
                    continue;
                }

                $previous = $files[$owner] ?? null;

                if($previous === null || [$lastPlayed, $modified] > [$previous[1], $previous[2]]){
                    $files[$owner] = [$path, $lastPlayed, $modified];
                }
            }

            $this->legacyFiles = $files;
        }

        return $this->legacyFiles[$xuid][0] ?? null;
    }

    private function findNamedFile(string $name) : ?string{
        $legacy = $this->filePath($name);
        $name = mb_strtolower($name, "UTF-8");
        $result = null;
        $lastPlayed = null;

        foreach(new FilesystemIterator($this->uuidPath) as $file){
            if(!$file->isFile() || $file->getExtension() !== "dat"){
                continue;
            }

            try{
                $data = $this->readFile($file->getPathname(), false);
                $storedName = $data?->getString("Name");

                if($storedName === null || mb_strtolower($storedName, "UTF-8") !== $name){
                    continue;
                }

                $played = $data->getLong("LastPlayed", 0);
            }catch(NbtException){
                continue;
            }

            if($lastPlayed === null || $played > $lastPlayed){
                $result = $file->getPathname();
                $lastPlayed = $played;
            }
        }

        if($result !== null || !is_file($legacy)){
            return $result;
        }

        try{
            $owner = $this->readFile($legacy, false)?->getString("Xuid");
        }catch(NbtException){
            return $legacy;
        }

        return $owner !== null && $this->isXuid($owner) && is_file($this->uuidFilePath($owner)) ? null : $legacy;
    }

    private function readFile(string $file, bool $quarantine = true) : ?CompoundTag{
        if(!is_file($file)){
            return null;
        }

        $compressed = @file_get_contents($file);
        $data = $compressed === false ? false : @zlib_decode($compressed);

        try{
            if($data === false){
                throw new NbtException("Cannot read or decompress the file");
            }

            return NbtSerializer::littleEndian()->read($data);
        }catch(NbtException $exception){
            if(!$quarantine){
                return null;
            }

            @rename($file, $file . "." . time() . ".broken");
            throw $exception;
        }
    }

    private function checkOwner(string $name, string $xuid, ?CompoundTag $data) : void{
        $owner = $data?->getString("Xuid");

        if($owner !== null && $owner !== $xuid){
            throw new RuntimeException("The player data for $name belongs to another Xbox account");
        }
    }

    private function filePath(string $name) : string{
        if($name === "" || strlen($name) > 64 || preg_match('//u', $name) !== 1){
            throw new RuntimeException("Invalid player name");
        }

        $key = rawurlencode(mb_strtolower($name, "UTF-8"));

        if(preg_match('/^(?:[0-9]+$|con|prn|aux|nul|com[0-9]|lpt[0-9])(?:\.|$)/D', $key) === 1){
            $key = "%" . bin2hex($key[0]) . substr($key, 1);
        }

        return Path::join($this->path, $key . ".dat");
    }

    private function uuidFilePath(string $xuid) : string{
        if(!$this->isXuid($xuid)){
            throw new RuntimeException("Invalid XUID");
        }

        $uuid = RamseyUuid::fromBytes(UUID::fromXuid($xuid)->getBytes());
        return Path::join($this->uuidPath, $uuid->toString() . ".dat");
    }

    private function isXuid(string $xuid) : bool{
        return $xuid !== "0" && preg_match('/^[0-9]{1,20}$/D', $xuid) === 1;
    }
}