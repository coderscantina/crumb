<?php

declare(strict_types=1);

namespace App\Enums;

/** What became of a consent beacon. The value is the status the endpoint answers with. */
enum BeaconResult: int
{
    case Recorded = 204;
    case Unknown = 404;
    case Invalid = 422;
    case Limited = 429;
}
