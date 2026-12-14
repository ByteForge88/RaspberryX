<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

enum PartyDestinationCookieIntent : string{

    case NOTIFY = "Notify";
    case OPT_IN = "OptIn";
    case OPT_OUT = "OptOut";

}