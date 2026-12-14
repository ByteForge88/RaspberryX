<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

enum BedrockPermissionLevel : int{

    case VISITOR = 0;
    case MEMBER = 1;
    case OPERATOR = 2;
    case CUSTOM = 3;

}