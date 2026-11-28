<?php

declare(strict_types=1);

namespace App\Enums;

/** `$defs/Mode` of the published config: what runs before a visitor chooses. */
enum ConsentMode: string
{
    case OptIn = 'opt-in';
    case OptOut = 'opt-out';
}
