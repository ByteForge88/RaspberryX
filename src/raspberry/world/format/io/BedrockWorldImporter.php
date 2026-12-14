<?php

declare(strict_types=1);

namespace raspberry\world\format\io;

use raspberry\entity\EntityFactory;
use raspberry\utils\Logger;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

use RuntimeException;

use function dirname;
use function fclose;
use function fgets;
use function function_exists;
use function getenv;
use function implode;
use function is_file;
use function proc_close;
use function proc_open;
use function rtrim;
use function sys_get_temp_dir;

/**
 * @internal
 */
final class BedrockWorldImporter{

    private const string CONVERTED_DIRECTORY = ".raspberryx";

    private function __construct(){
    }

    public static function exists(string $path) : bool{
        return is_file(Path::join($path, "level.dat")) && is_file(Path::join($path, "db", "CURRENT"));
    }

    public static function convertedPath(string $path) : string{
        return Path::join($path, self::CONVERTED_DIRECTORY);
    }

    public static function convert(string $path, Logger $logger) : void{
        if(!function_exists("proc_open")){
            throw new RuntimeException("Bedrock world import requires PHP proc_open()");
        }

        $python = getenv("RASPBERRY_LEVELDB_PYTHON");
        $command = $python !== false && $python !== "" ? [$python] : (PHP_OS_FAMILY === "Windows" ? ["py", "-3.14"] : ["python3.14"]);
        $root = dirname(__DIR__, 5);
        $filesystem = new Filesystem();
        $script = $filesystem->tempnam(sys_get_temp_dir(), "raspberryx-import-", ".py");
        $registry = null;

        try{
            $registry = $filesystem->tempnam(sys_get_temp_dir(), "raspberryx-blocks-", ".json");
            $filesystem->copy(Path::join($root, "tools", "import-bedrock-world.py"), $script, true);
            $filesystem->copy(Path::join($root, "resources", "vanilla", "block_states.json"), $registry, true);
            $logger->info("Detected Bedrock LevelDB world at {$path}. Converting before startup.");
            $mobs = implode(",", EntityFactory::getRegistered());
            $process = @proc_open([...$command, "-u", $script, "--startup", "--registry", $registry, "--mob-types", $mobs, $path], [
                0 => ["pipe", "r"],
                1 => ["pipe", "w"],
                2 => ["redirect", 1]
            ], $pipes);

            if($process === false){
                throw new RuntimeException("Could not start the Bedrock world importer. Check the Python 3.14 executable.");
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
                throw new RuntimeException("Bedrock world conversion failed for {$path}. Check the importer output and the Python 3.14 dependencies.");
            }
        }finally{
            $filesystem->remove($registry === null ? $script : [$script, $registry]);
        }
    }
}