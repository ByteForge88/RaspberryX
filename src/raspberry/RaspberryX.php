<?php

declare(strict_types=1);

namespace raspberry;

use raspberry\wizard\SetupWizard;

use Symfony\Component\Filesystem\Path;

use Phar;
use RuntimeException;
use Throwable;

use function dirname;
use function extension_loaded;
use function fwrite;
use function is_file;

if(PHP_SAPI !== "cli"){
    exit("RaspberryX must run from the command line.\n");
}

try{
    if(PHP_VERSION_ID < 80512 || PHP_VERSION_ID >= 80600){
        throw new RuntimeException("RaspberryX requires PHP 8.5.12 or a later PHP 8.5 release");
    }

    if(PHP_INT_SIZE !== 8){
        throw new RuntimeException("RaspberryX requires 64-bit PHP");
    }

    foreach(["phar", "webrtc", "openssl", "json", "zlib", "ffi"] as $extension){
        if(!extension_loaded($extension)){
            throw new RuntimeException("Required PHP extension is missing: {$extension}");
        }
    }

    if(PHP_VERSION_ID === 80512){
        fwrite(STDERR, "[WARNING] PHP " . PHP_VERSION . " is missing security fixes. Update to PHP 8.5.13 or a later PHP 8.5 release with a matching WebRTC extension." . PHP_EOL);
    }

    $codePath = dirname(__DIR__, 2);
    $autoload = $codePath . "/vendor/autoload.php";

    if(!is_file($autoload)){
        throw new RuntimeException("Composer dependencies are missing. " . "Install them before starting or building RaspberryX.");
    }

    require_once $autoload;

    $pharPath = Phar::running(false);

    $dataPath = $pharPath !== "" ? Path::getDirectory($pharPath) : $codePath;

    if(!(new SetupWizard(Path::join($dataPath, "server.properties")))->run()){
        exit(1);
    }

    $server = new Server($dataPath);
    $server->start();
}catch(Throwable $exception){
    fwrite(STDERR, "[FATAL] " . $exception::class . ": " . $exception->getMessage() . PHP_EOL . $exception->getTraceAsString() . PHP_EOL);

    exit(1);
}