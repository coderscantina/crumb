<?php

declare(strict_types=1);

namespace App\Enums;

/** What runs the browser (decision 0008). The values are `$defs/Driver` in the schema. */
enum ScanDriver: string
{
    /** packages/scanner, pulling jobs from GET /api/scanner/jobs. */
    case Worker = 'playwright-worker';

    /** Cloudflare Browser Run, called from the RunCloudflareScan job. */
    case Cloudflare = 'cloudflare';

    /** The driver this install is configured for, `scanner.driver`. */
    public static function configured(): self
    {
        return config('scanner.driver') === 'cloudflare' ? self::Cloudflare : self::Worker;
    }
}
