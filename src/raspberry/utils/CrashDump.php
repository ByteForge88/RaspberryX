<?php

declare(strict_types=1);

namespace raspberry\utils;

use RuntimeException;
use Throwable;

use function array_slice;
use function bin2hex;
use function error_get_last;
use function file_put_contents;
use function fwrite;
use function gmdate;
use function in_array;
use function is_dir;
use function is_file;
use function mkdir;
use function php_uname;
use function random_bytes;
use function register_shutdown_function;
use function rename;
use function str_repeat;
use function str_replace;
use function strlen;
use function substr;
use function unlink;

/**
 * @internal
 */
final class CrashDump{

    private bool $reported = false;

    private string $reserve;

    private string $version = "unavailable";

    private ?int $protocol = null;

    private readonly string $dataPath;

    private readonly string $codePath;

    public function __construct(string $dataPath, string $codePath){
        $this->dataPath = $dataPath;
        $this->codePath = $codePath;

        $this->reserve = str_repeat(" ", 262144);

        register_shutdown_function(function() : void{
            $this->reserve = "";
            $error = error_get_last();

            if($error !== null && in_array($error["type"], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR], true)){
                $this->report($error);
            }
        });
    }

    public function setServerInfo(string $version, int $protocol) : void{
        $this->version = $version;
        $this->protocol = $protocol;
    }

    /**
     * @param Throwable|array{type: int, message: string, file: string, line: int} $error
     */
    public function report(Throwable|array $error) : void{
        if($this->reported){
            return;
        }

        $this->reported = true;
        $this->reserve = "";

        try{
            $protocol = $this->protocol ?? "unavailable";
            $report = "RaspberryX crash dump\n" .
                "Date: " . gmdate("Y-m-d H:i:s") . " UTC\n" .
                "Server: {$this->version}\n" .
                "Protocol: {$protocol}\n" .
                "PHP: " . PHP_VERSION . "\n" .
                "OS: " . php_uname("s") . " " . php_uname("r") . " (" . php_uname("m") . ")\n\n";

            if($error instanceof Throwable){
                $report .= self::formatException($error);
            }else{
                $report .= "PHP fatal error ({$error["type"]}): " . substr($error["message"], 0, 4096) . "\n" .
                    "Location: {$error["file"]}:{$error["line"]}\n";
            }

            $dataPath = str_replace("\\", "/", $this->dataPath);
            $report = str_replace([$this->codePath . "/", $dataPath . "/", str_replace("/", "\\", $dataPath) . "\\"], "", $report);
            $path = $this->save($report);
            fwrite(STDERR, "[FATAL] Crash dump saved to {$path}" . PHP_EOL);
        }catch(Throwable $exception){
            fwrite(STDERR, "[FATAL] Could not save crash dump: " . $exception->getMessage() . PHP_EOL);
        }
    }

    private static function formatException(Throwable $error) : string{
        $report = "";

        for($depth = 0; $error !== null && $depth < 8; ++$depth, $error = $error->getPrevious()){
            $report .= ($depth === 0 ? "" : "\nCaused by ") . $error::class . ": " . substr($error->getMessage(), 0, 4096) . "\n" .
                "Location: " . $error->getFile() . ":" . $error->getLine() . "\n";

            foreach(array_slice($error->getTrace(), 0, 32) as $index => $frame){
                $location = isset($frame["file"]) ? $frame["file"] . ":" . ($frame["line"] ?? 0) : "[internal function]";
                $call = ($frame["class"] ?? "") . ($frame["type"] ?? "") . $frame["function"];
                $report .= "#{$index} {$location} {$call}()\n";
            }
        }

        return $report;
    }

    private function save(string $report) : string{
        $directory = $this->dataPath . "/crashdumps";

        if(!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)){
            throw new RuntimeException("Cannot create {$directory}");
        }

        $path = $directory . "/crash-" . gmdate("Y-m-d_H.i.s") . "-" . bin2hex(random_bytes(4)) . ".txt";
        $temporary = $path . ".tmp";

        try{
            if(@file_put_contents($temporary, $report) !== strlen($report) || !@rename($temporary, $path)){
                throw new RuntimeException("Cannot write {$path}");
            }
        }finally{
            if(is_file($temporary)){
                @unlink($temporary);
            }
        }

        return $path;
    }
}