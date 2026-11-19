<?php

namespace App\Enums;

enum RequestType: string
{
    /** Employee wants to work on a given date (optionally a given shift). */
    case WishWork = 'wish_work';
    /** Employee wants a given date off. */
    case WishOff = 'wish_off';
    case Vacation = 'vacation';
    case Swap = 'swap';
}
