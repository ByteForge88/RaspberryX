<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

enum StructureTemplateRequestOperation : int{

    case NONE = 0;
    case EXPORT_FROM_SAVE = 1;
    case EXPORT_FROM_LOAD = 2;
    case QUERY = 3;

}