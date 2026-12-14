<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

enum StructureTemplateResponseType : int{

    case NONE = 0;
    case EXPORT = 1;
    case QUERY = 2;

}