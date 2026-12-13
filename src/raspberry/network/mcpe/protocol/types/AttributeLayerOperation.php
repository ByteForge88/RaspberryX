<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

enum AttributeLayerOperation : int{

    case UPDATE_LAYERS = 0;
    case UPDATE_SETTINGS = 1;
    case UPDATE_ENVIRONMENT = 2;
    case REMOVE_ENVIRONMENT = 3;

}