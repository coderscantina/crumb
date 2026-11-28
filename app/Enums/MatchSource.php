<?php

declare(strict_types=1);

namespace App\Enums;

/** Where what a finding is came from (scanner protocol, matching). */
enum MatchSource: string
{
    /** One of the project's own services lists it. */
    case Service = 'service';

    /** The pinned Open Cookie Database knows it. */
    case Ocd = 'ocd';

    /** A model suggested it. Never applied until a person confirms it. */
    case Ai = 'ai';
}
