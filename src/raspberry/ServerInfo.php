<?php

declare(strict_types=1);

namespace raspberry;

class ServerInfo{

    public const string NAME = "RaspberryX";

    public const string VERSION = "1.1.2-alpha2";

    public const string PLUGIN_API = self::VERSION;

    public const string LICENSE = "GNU Lesser General Public License v3.0";

    public const bool IS_DEVELOPMENT = false;

    private function __construct(){
    }

    public static function isDevelopmentBuild() : bool{
        if(self::IS_DEVELOPMENT){
            $server = Server::getInstance();
            $server->getLogger()->warning($server->getLanguage()->translate("server.build.development"));
            return true;
        }

        return false;
    }
}