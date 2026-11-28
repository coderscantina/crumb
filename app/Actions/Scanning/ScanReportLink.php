<?php

declare(strict_types=1);

namespace App\Actions\Scanning;

use App\Models\Scan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\URL;

/**
 * The link to one scan's report that works without signing in: the report
 * page with the expiry and signature of the report's API route, which the
 * page passes on when it loads the report. The signature covers the scan id
 * and the expiry, so it opens that one report until then and nothing else.
 */
final class ScanReportLink
{
    public const int DAYS = 30;

    /**
     * @return array{url: string, expiresAt: CarbonImmutable}
     */
    public static function for(Scan $scan): array
    {
        $expiresAt = CarbonImmutable::now()->addDays(self::DAYS)->startOfMinute();
        $api = URL::temporarySignedRoute('scan-reports.show', $expiresAt, ['scan' => $scan->id]);
        $query = (string) parse_url($api, PHP_URL_QUERY);

        return ['url' => url("/reports/scans/{$scan->id}").'?'.$query, 'expiresAt' => $expiresAt];
    }
}
