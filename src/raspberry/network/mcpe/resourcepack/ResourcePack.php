<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\resourcepack;

use raspberry\utils\UUID;

use InvalidArgumentException;
use PharData;
use RuntimeException;
use Throwable;

final class ResourcePack{

    public const int CHUNK_SIZE = 102400;

    public readonly UUID $id;

    public readonly string $version;

    public readonly int $size;

    public readonly string $sha256;

    private mixed $stream;

    private readonly int $modifiedAt;

    /**
     * @param resource $stream
     */
    private function __construct(UUID $id, string $version, int $size, string $sha256, mixed $stream, int $modifiedAt){
        $this->id = $id;
        $this->version = $version;
        $this->size = $size;
        $this->sha256 = $sha256;
        $this->stream = $stream;
        $this->modifiedAt = $modifiedAt;
    }

    public static function fromFile(string $path) : self{
        $path = realpath($path);

        if($path === false || !is_file($path) || ($stream = @fopen($path, "rb")) === false){
            throw new InvalidArgumentException("Resource pack must be a readable local archive");
        }

        try{
            if(fread($stream, 4) !== "PK\x03\x04"){
                throw new InvalidArgumentException("Resource pack must be a ZIP archive");
            }

            $archive = new PharData($path);

            if(!isset($archive["manifest.json"]) || $archive["manifest.json"]->getSize() > 65536){
                throw new InvalidArgumentException("Resource pack must have a root manifest.json");
            }

            $manifest = json_decode($archive["manifest.json"]->getContent(), true, 32, JSON_THROW_ON_ERROR);
            $header = $manifest["header"] ?? null;
            $version = $header["version"] ?? null;
            $id = $header["uuid"] ?? null;

            if(is_array($version) && array_is_list($version) && count($version) === 3 &&
                !array_any($version, static fn(mixed $part) : bool => !is_int($part) || $part < 0)){
                $version = implode(".", $version);
            }

            if(!is_string($id) || !is_string($version) || strlen($version) > 64 ||
                preg_match('/^\d+\.\d+\.\d+(?:-[a-z0-9.-]+)?(?:\+[a-z0-9.-]+)?$/iD', $version) !== 1){
                throw new InvalidArgumentException("Resource pack manifest must have a UUID and semantic version");
            }

            $modules = $manifest["modules"] ?? null;

            if(!is_array($modules) || $modules === [] ||
                array_any($modules, static fn(mixed $module) : bool => !is_array($module) || ($module["type"] ?? null) !== "resources")){
                throw new InvalidArgumentException("The archive must declare resource modules");
            }

            $stat = fstat($stream);

            if($stat === false || !rewind($stream)){
                throw new RuntimeException("Could not open the resource pack for hashing");
            }

            $hash = hash_init("sha256");

            if(hash_update_stream($hash, $stream) !== $stat["size"]){
                throw new RuntimeException("Could not hash the complete resource pack");
            }

            return new self(UUID::fromString($id), $version, $stat["size"], hash_final($hash, true), $stream, $stat["mtime"]);
        }catch(Throwable $error){
            fclose($stream);
            throw $error;
        }
    }

    public function getNetworkId() : string{
        return $this->id->toString() . "_" . $this->version;
    }

    public function getChunkCount() : int{
        return intdiv($this->size - 1, self::CHUNK_SIZE) + 1;
    }

    public function readChunk(int $index) : string{
        if($index < 0 || $index >= $this->getChunkCount()){
            throw new InvalidArgumentException("Resource-pack chunk index is out of range");
        }

        $offset = $index * self::CHUNK_SIZE;
        $length = min(self::CHUNK_SIZE, $this->size - $offset);
        $stat = fstat($this->stream);

        if($stat === false || $stat["size"] !== $this->size || $stat["mtime"] !== $this->modifiedAt ||
            fseek($this->stream, $offset) !== 0){
            throw new RuntimeException("Resource pack changed after registration");
        }

        $data = fread($this->stream, $length);

        if($data === false || strlen($data) !== $length){
            throw new RuntimeException("Could not read the complete resource-pack chunk");
        }

        return $data;
    }
}