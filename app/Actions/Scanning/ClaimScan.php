<?php

declare(strict_types=1);

namespace App\Actions\Scanning;

use App\Enums\ScanDriver;
use App\Enums\ScanStatus;
use App\Models\Scan;
use App\Models\ScannerInstallation;
use App\Support\CurrentTeam;
use Illuminate\Database\Eloquent\Builder;

/**
 * Hands the oldest waiting scan to a worker, across every team: a queued
 * one, or one whose claim timed out. The claim is a compare-and-set on
 * status and claim time, so two workers polling at once never get the same
 * scan. The pages are fixed at the claim.
 *
 * A claim that timed out leaves a note in the scan's errors, and a scan
 * whose claim timed out `MAX_TIMEOUTS` times fails instead of being handed
 * out again, so a page that hangs every worker cannot hold the queue.
 */
final readonly class ClaimScan
{
    public const int MAX_TIMEOUTS = 2;

    public const string TIMED_OUT = 'The scanner did not report back before its claim timed out.';

    public function __construct(private ResolvePages $pages, private CurrentTeam $team) {}

    public function next(ScannerInstallation $installation, ScanDriver $driver = ScanDriver::Worker): ?Scan
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $candidate = $this->waiting($driver)->orderBy('id')->first();

            if ($candidate === null) {
                return null;
            }

            $scan = $this->claim($candidate, $installation);

            if ($scan !== null) {
                return $scan;
            }
        }

        return null;
    }

    /**
     * Claims this scan if nobody else did in the meantime, and fixes its
     * pages. A project without pages fails at once.
     */
    public function claim(Scan $scan, ?ScannerInstallation $installation = null): ?Scan
    {
        $timedOut = $scan->status === ScanStatus::Running;
        $timeouts = count(array_filter($scan->errors, fn (array $error): bool => $error['message'] === self::TIMED_OUT)) + ($timedOut ? 1 : 0);
        $errors = $timedOut ? [...$scan->errors, ['url' => null, 'pass' => null, 'message' => self::TIMED_OUT]] : $scan->errors;

        if ($timeouts >= self::MAX_TIMEOUTS) {
            Scan::query()->withoutTeamScope()
                ->whereKey($scan->id)
                ->where('status', $scan->status)
                ->where('claimed_at', $scan->claimed_at)
                ->update(['status' => ScanStatus::Failed, 'finished_at' => now(), 'errors' => json_encode($errors, JSON_THROW_ON_ERROR)]);

            return null;
        }

        $claimed = Scan::query()->withoutTeamScope()
            ->whereKey($scan->id)
            ->where('status', $scan->status)
            ->where('claimed_at', $scan->claimed_at)
            ->update(['status' => ScanStatus::Running, 'claimed_at' => now(), 'installation_id' => $installation?->id, 'errors' => json_encode($errors, JSON_THROW_ON_ERROR)]);

        if ($claimed !== 1) {
            return null;
        }

        $scan = Scan::query()->withoutTeamScope()->with('project')->findOrFail($scan->id);
        $pages = $this->team->run($scan->team_id, fn (): array => $this->pages->for($scan->project));

        if ($pages === []) {
            $scan->fill([
                'status' => ScanStatus::Failed,
                'finished_at' => now(),
                'errors' => [['url' => null, 'pass' => null, 'message' => 'The project has no domains or start URLs to scan.']],
            ])->save();

            return null;
        }

        $scan->fill(['pages' => $pages])->save();

        return $scan;
    }

    /**
     * @return Builder<Scan>
     */
    private function waiting(ScanDriver $driver): Builder
    {
        return Scan::query()->withoutTeamScope()
            ->where('driver', $driver)
            ->where(fn (Builder $query) => $query
                ->where('status', ScanStatus::Queued)
                ->orWhere(fn (Builder $stale) => $stale
                    ->where('status', ScanStatus::Running)
                    ->where('claimed_at', '<', now()->subMinutes((int) config('scanner.claim_timeout_minutes')))));
    }
}
