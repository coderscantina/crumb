<?php

declare(strict_types=1);

namespace App\Enums;

/** Where a banner experiment is. Only a running one reaches the next publish. */
enum ExperimentStatus: string
{
    /** Variant b is being set up and can still change. */
    case Draft = 'draft';

    /** The next publish shows variant b to its share of new visitors. */
    case Running = 'running';

    /** Ended; the next publish shows the main banner to everyone. */
    case Stopped = 'stopped';

    /** Ended with variant b copied into the main banner. */
    case Applied = 'applied';
}
