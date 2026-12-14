<?php

declare(strict_types=1);

namespace raspberry\network\mcpe\protocol\types;

enum StoreOfferRedirectType : int{

    case MARKETPLACE_OFFER = 0;
    case DRESSING_ROOM_OFFER = 1;
    case THIRD_PARTY_SERVER_PAGE = 2;

}