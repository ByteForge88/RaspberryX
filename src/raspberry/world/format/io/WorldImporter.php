<?php

declare(strict_types=1);

namespace raspberry\world\format\io;

use raspberry\entity\EntityFactory;
use raspberry\utils\Logger;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

use FilesystemIterator;
use RuntimeException;

use function dirname;
use function fclose;
use function fgets;
use function file_get_contents;
use function file_put_contents;
use function function_exists;
use function getenv;
use function implode;
use function is_dir;
use function is_file;
use function proc_close;
use function proc_open;
use function rtrim;
use function str_ends_with;
use function strlen;
use function sys_get_temp_dir;
use function unlink;

/**
 * @internal
 */
final class WorldImporter{

    public const string BEDROCK = "Bedrock LevelDB";

    public const string ANVIL = "Java Anvil";

    private const string CONVERTED_DIRECTORY = ".raspberryx";

    private function __construct(){
    }

    public static function detect(string $path) : ?string{
        if(!is_file(Path::join($path, "level.dat"))){
            return null;
        }

        if(is_file(Path::join($path, "db", "CURRENT"))){
            return self::BEDROCK;
        }

        $region = Path::join($path, "region");

        if(is_dir($region)){
            foreach(new FilesystemIterator($region) as $file){
                if($file->isFile() && str_ends_with($file->getFilename(), ".mca")){
                    return self::ANVIL;
                }
            }
        }

        return null;
    }

    public static function convertedPath(string $path) : string{
        return Path::join($path, self::CONVERTED_DIRECTORY);
    }

    public static function convert(string $path, string $format, string $chunker, Logger $logger) : void{
        if(!function_exists("proc_open")){
            throw new RuntimeException("World import requires PHP proc_open()");
        }

        if($format === self::ANVIL && !is_file($chunker)){
            throw new RuntimeException("Java Anvil world import requires Chunker. Place the Chunker CLI JAR at {$chunker}.");
        }

        $options = $format === self::ANVIL ? ["--chunker", $chunker] : [];
        $python = getenv("RASPBERRY_LEVELDB_PYTHON");
        $command = $python !== false && $python !== "" ? [$python] : (PHP_OS_FAMILY === "Windows" ? ["py", "-3.14"] : ["python3.14"]);
        $root = dirname(__DIR__, 5);
        $filesystem = new Filesystem();
        $script = $filesystem->tempnam(sys_get_temp_dir(), "raspberryx-import-", ".py");
        $registry = null;

        try{
            $registry = $filesystem->tempnam(sys_get_temp_dir(), "raspberryx-blocks-", ".json");
            foreach([
                $script => Path::join($root, "tools", "import-bedrock-world.py"),
                $registry => Path::join($root, "resources", "vanilla", "block_states.json")
            ] as $temporary => $resource){
                // Keep the temp file's writable permissions when extracting from a PHAR.
                $contents = @file_get_contents($resource);
                if($contents === false || @file_put_contents($temporary, $contents) !== strlen($contents)){
                    throw new RuntimeException("Could not extract world import file {$resource} to {$temporary}");
                }
            }

            $logger->info("Detected {$format} world at {$path}. Converting before startup.");
            $mobs = implode(",", EntityFactory::getRegistered());
            $process = @proc_open([...$command, "-u", $script, "--startup", "--registry", $registry, "--mob-types", $mobs, ...$options, $path], [
                0 => ["pipe", "r"],
                1 => ["pipe", "w"],
                2 => ["redirect", 1]
            ], $pipes);

            if($process === false){
                throw new RuntimeException("Could not start the world importer. Check the Python 3.14 executable.");
            }

            fclose($pipes[0]);

            try{
                while(($line = fgets($pipes[1])) !== false){
                    $logger->info(rtrim($line));
                }
            }finally{
                fclose($pipes[1]);
                $status = proc_close($process);
            }

            if($status !== 0 || !RaspberryWorldProvider::exists(self::convertedPath($path))){
                throw new RuntimeException("{$format} world conversion failed for {$path}. Check the importer output and the Python 3.14 dependencies.");
            }
        }finally{
            foreach($registry === null ? [$script] : [$script, $registry] as $temporary){
                if(!@unlink($temporary) && is_file($temporary)){
                    $logger->warning("Could not delete temporary world import file {$temporary}");
                }
            }
        }
    }
}