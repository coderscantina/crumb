<?php

declare(strict_types=1);

namespace App\Enums;

enum FindingType: string
{
    /** A cookie; `scope` is its domain as the browser reports it. */
    case Cookie = 'cookie';

    /** A localStorage or sessionStorage key; `scope` is `local` or `session`. */
    case Storage = 'storage';

    /** A host other than the page's that received a request. */
    case Request = 'request';
}
