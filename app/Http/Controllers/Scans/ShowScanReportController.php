<?php

declare(strict_types=1);

namespace App\Http\Controllers\Scans;

use App\Actions\Scanning\BuildScanReport;
use App\Enums\ScanStatus;
use App\Models\Scan;
use App\Support\CurrentTeam;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/scan-reports/{scan}: one finished scan's report for whoever holds
 * its signed link, without signing in. The `signed` middleware has checked
 * the signature and the expiry before this runs; the link names one scan
 * and opens nothing else. A scan that is gone or not finished is a 404.
 */
final class ShowScanReportController
{
    public function __invoke(Request $request, string $scan, BuildScanReport $report, CurrentTeam $team): JsonResponse
    {
        $found = Scan::query()->withoutTeamScope()->where('status', ScanStatus::Done)->findOrFail($scan);
        $expiresAt = CarbonImmutable::createFromTimestamp($request->integer('expires'));

        return response()
            ->json(['data' => $team->run($found->team_id, fn () => $report->execute($found, $expiresAt))])
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex');
    }
}
