<?php

namespace App\Enums;

enum RequestStatus: string
{
    case Open = 'open';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
