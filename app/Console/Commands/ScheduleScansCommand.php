<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Scanning\QueueScan;
use App\Enums\PublicationStatus;
use App\Enums\ScanDriver;
use App\Enums\ScanStatus;
use App\Models\Project;
use App\Models\Publication;
use App\Models\Scan;
use App\Models\ScanSettings;
use Illuminate\Console\Command;

class ScheduleScansCommand extends Command
{
    protected $signature = 'scans:schedule';

    protected $description = 'Queue the weekly scan of every published project that is due, and fail Cloudflare scans that stopped';

    public function handle(QueueScan $queue): int
    {
        $due = now()->subDays(7);
        $queued = 0;

        Project::query()->withoutTeamScope()
            ->whereIn('id', Publication::query()->withoutTeamScope()->where('status', PublicationStatus::Published)->select('project_id'))
            ->whereNotIn('id', ScanSettings::query()->withoutTeamScope()->where('weekly', false)->select('project_id'))
            ->whereNotIn('id', Scan::query()->withoutTeamScope()->where('created_at', '>', $due)->select('project_id'))
            ->orderBy('id')
            ->each(function (Project $project) use ($queue, &$queued): void {
                if ($project->domains !== []) {
                    $queue->execute($project, Scan::SCHEDULE);
                    $queued++;
                }
            });

        // A worker scan whose claim timed out is handed out again; a
        // Cloudflare scan has nobody to pick it up, so it fails.
        $stopped = Scan::query()->withoutTeamScope()
            ->where('driver', ScanDriver::Cloudflare)
            ->where('status', ScanStatus::Running)
            ->where('claimed_at', '<', now()->subMinutes((int) config('scanner.claim_timeout_minutes')))
            ->get();
        foreach ($stopped as $scan) {
            $scan->fill([
                'status' => ScanStatus::Failed,
                'finished_at' => now(),
                'errors' => [['url' => null, 'pass' => null, 'message' => 'The Cloudflare scan stopped without a result.']],
            ])->save();
        }

        $this->components->info("Queued {$queued} weekly scan(s), failed {$stopped->count()} stopped one(s).");

        return self::SUCCESS;
    }
}
