<?php

declare(strict_types=1);

namespace App\Actions\Scanning;

use App\Enums\ScanDriver;
use App\Enums\ScanStatus;
use App\Jobs\RunCloudflareScan;
use App\Models\Project;
use App\Models\Scan;
use App\Models\User;

/**
 * Queues a scan of a project with the install's driver, unless one is
 * already queued or running, which is then returned instead. A Cloudflare
 * scan starts its job right away; a worker scan waits to be pulled.
 */
final readonly class QueueScan
{
    public function execute(Project $project, string $trigger, ?User $user = null): Scan
    {
        $open = Scan::query()->withoutTeamScope()
            ->where('project_id', $project->id)
            ->whereIn('status', [ScanStatus::Queued, ScanStatus::Running])
            ->first();

        if ($open !== null) {
            return $open;
        }

        $scan = new Scan([
            'project_id' => $project->id,
            'driver' => ScanDriver::configured(),
            'trigger' => $trigger,
            'status' => ScanStatus::Queued,
            'requested_by' => $user?->id,
        ]);
        $scan->team_id = $project->team_id;
        $scan->save();

        if ($scan->driver === ScanDriver::Cloudflare) {
            // After commit, so the job never runs before the row it reads exists.
            RunCloudflareScan::dispatch($scan->id)->afterCommit();
        }

        return $scan;
    }
}
