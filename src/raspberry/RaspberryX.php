<?php

declare(strict_types=1);

namespace raspberry;

use raspberry\network\mcpe\protocol\ProtocolInfo;
use raspberry\utils\CrashDump;
use raspberry\wizard\SetupWizard;

use Symfony\Component\Filesystem\Path;

use Phar;
use RuntimeException;
use Throwable;

use function class_exists;
use function dirname;
use function extension_loaded;
use function fwrite;
use function ini_set;
use function is_file;

if(PHP_SAPI !== "cli"){
    exit("RaspberryX must run from the command line.\n");
}

$codePath = dirname(__DIR__, 2);
$pharPath = class_exists(Phar::class, false) ? Phar::running(false) : "";
$dataPath = $pharPath !== "" ? dirname($pharPath) : $codePath;

require_once __DIR__ . "/utils/CrashDump.php";
$crashDump = new CrashDump($dataPath, $codePath);
ini_set("zend.exception_ignore_args", "1");

try{
    if(PHP_VERSION_ID < 80512 || PHP_VERSION_ID === 80600 || PHP_VERSION_ID >= 80700){
        throw new RuntimeException("RaspberryX requires PHP 8.5.12 or later in the 8.5 series, or PHP 8.6.1 or later in the 8.6 series");
    }

    if(PHP_INT_SIZE !== 8){
        throw new RuntimeException("RaspberryX requires 64-bit PHP");
    }

    foreach(["phar", "webrtc", "openssl", "json", "zlib", "ffi"] as $extension){
        if(!extension_loaded($extension)){
            throw new RuntimeException("Required PHP extension is missing: {$extension}");
        }
    }

    //we do have the fixes
    /**if(PHP_VERSION_ID === 80512){
        fwrite(STDERR, "[WARNING] PHP " . PHP_VERSION . " is missing security fixes. Update to PHP 8.5.13 or a later PHP 8.5 release with a matching WebRTC extension." . PHP_EOL);
    }*/

    $autoload = $codePath . "/vendor/autoload.php";

    if(!is_file($autoload)){
        throw new RuntimeException("Composer dependencies are missing. " . "Install them before starting or building RaspberryX.");
    }

    require_once $autoload;
    $crashDump->setServerInfo(ServerInfo::VERSION, ProtocolInfo::CURRENT_PROTOCOL);

    if(!(new SetupWizard(Path::join($dataPath, "server.properties")))->run()){
        exit(1);
    }

    $server = new Server($dataPath);
    $server->start();
}catch(Throwable $exception){
    $crashDump->report($exception);
    fwrite(STDERR, "[FATAL] " . $exception::class . ": " . $exception->getMessage() . PHP_EOL . $exception->getTraceAsString() . PHP_EOL);

    exit(1);
}