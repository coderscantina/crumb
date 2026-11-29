<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a visitor did with the banner, read off a record's choices the way
 * the statistics read it: accepted everything asked (also when nothing was
 * asked), rejected everything, or chose per category.
 */
enum ConsentOutcome: string
{
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Partial = 'partial';
}
