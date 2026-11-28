<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Scanning\ClaimScan;
use App\Actions\Scanning\CloudflareDriver;
use App\Actions\Scanning\IngestScanResult;
use App\Actions\Scanning\ValidateScanResult;
use App\Enums\ScanStatus;
use App\Models\Scan;
use Throwable;

/**
 * Runs one queued scan on Cloudflare Browser Run, then stores its result the
 * way a worker's result is stored. Never retried: a scan that failed halfway
 * is requested again, and a second attempt would bill every page again.
 *
 * Its timeout outlasts the 50 seconds shared-host mode gives queue:work, so
 * a cron-drained queue still finishes a 50-page scan. On the database queue,
 * `DB_QUEUE_RETRY_AFTER` must be above that as well (docs/scanning.md).
 */
class RunCloudflareScan extends QueuedJob
{
    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public readonly string $scanId)
    {
        $this->onQueue('default');
    }

    protected function execute(): void
    {
        $scan = Scan::query()->withoutTeamScope()->find($this->scanId);

        if ($scan === null || $scan->status !== ScanStatus::Queued) {
            return;
        }

        $scan = app(ClaimScan::class)->claim($scan);

        if ($scan === null) {
            return;
        }

        $result = app(ValidateScanResult::class)->execute($scan, app(CloudflareDriver::class)->run($scan));
        app(IngestScanResult::class)->execute($scan, $result);
    }

    /** A scan that never started fails here; one that stopped mid-run fails once its claim times out (scans:schedule). */
    protected function handleFailure(Throwable $e): void
    {
        $scan = Scan::query()->withoutTeamScope()->find($this->scanId);

        if ($scan?->status->isOpen()) {
            $scan->fill([
                'status' => ScanStatus::Failed,
                'finished_at' => now(),
                'errors' => [['url' => null, 'pass' => null, 'message' => mb_substr($e->getMessage(), 0, 500) ?: 'The Cloudflare scan failed.']],
            ])->save();
        }

        report($e);
    }
}
