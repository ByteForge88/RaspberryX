<?php

declare(strict_types=1);

namespace raspberry\player;

use raspberry\nbt\NbtException;
use raspberry\nbt\NbtSerializer;
use raspberry\nbt\tag\CompoundTag;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

use RuntimeException;

use function bin2hex;
use function file_get_contents;
use function is_file;
use function mb_strtolower;
use function preg_match;
use function rawurlencode;
use function rename;
use function strlen;
use function substr;
use function time;
use function zlib_decode;
use function zlib_encode;

use const ZLIB_ENCODING_DEFLATE;

class PlayerDataStorage{

    private string $path;

    private Filesystem $filesystem;

    public function __construct(string $path){
        $this->path = $path;
        $this->filesystem = new Filesystem();
        $this->filesystem->mkdir($path);
    }

    public function exists(string $name) : bool{
        return is_file($this->filePath($name));
    }

    public function load(string $name, ?string $xuid = null) : ?CompoundTag{
        $file = $this->filePath($name);
        $data = $this->readFile($file);

        if($xuid === null){
            return $data;
        }

        if($data !== null){
            $this->checkOwner($name, $xuid, $data);
            return $data;
        }

        return $this->readFile($this->legacyFilePath($xuid));
    }

    public function save(string $name, CompoundTag $data, ?string $xuid = null) : void{
        $file = $this->filePath($name);
        $legacy = $xuid === null ? null : $this->legacyFilePath($xuid);

        if($xuid !== null){
            $this->checkOwner($name, $xuid, $this->readFile($file));
            $data->setString("Xuid", $xuid);
        }

        $compressed = zlib_encode(NbtSerializer::littleEndian()->write($data), ZLIB_ENCODING_DEFLATE);

        if($compressed === false){
            throw new RuntimeException("Cannot compress the player data of {$name}");
        }

        $this->filesystem->dumpFile($file, $compressed);

        if($legacy !== null && is_file($legacy) && !is_file($legacy . ".migrated")){
            $this->filesystem->rename($legacy, $legacy . ".migrated");
        }
    }

    private function readFile(string $file) : ?CompoundTag{
        if(!is_file($file)){
            return null;
        }

        $compressed = file_get_contents($file);
        $data = $compressed === false ? false : @zlib_decode($compressed);

        try{
            if($data === false){
                throw new NbtException("Cannot read or decompress the file");
            }

            return NbtSerializer::littleEndian()->read($data);
        }catch(NbtException $exception){
            @rename($file, $file . "." . time() . ".broken");
            throw $exception;
        }
    }

    private function checkOwner(string $name, string $xuid, ?CompoundTag $data) : void{
        $owner = $data?->getString("Xuid");

        if($owner !== null && $owner !== $xuid){
            throw new RuntimeException("The player data for {$name} belongs to another Xbox account");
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

    private function legacyFilePath(string $xuid) : string{
        if(preg_match('/^\d{1,20}$/D', $xuid) !== 1){
            throw new RuntimeException("Invalid XUID");
        }

        return Path::join($this->path, $xuid . ".dat");
    }
}