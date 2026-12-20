<?php

namespace App\Enums;

enum ItemDecision: string
{
    case Exclude = 'exclude';
    case AcceptAnalog = 'accept_analog';
    case Restore = 'restore';
}
