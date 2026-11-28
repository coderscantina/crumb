<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ConsentRecord;
use App\Models\ConsentSetting;
use App\Models\Team;
use Illuminate\Console\Command;

/**
 * Deletes consent records past their team's retention (consent model,
 * consent records). Scheduled daily; on a shared host the cron line's
 * `schedule:run` runs it. Deletes in batches, so a first run over years of
 * records never holds one long lock on the table the beacon writes to.
 *
 * Records outlive their project and team (decision 0016), so the purge goes
 * by the team ids the records carry, and a deleted team's settings row keeps
 * its retention until its last record is gone.
 */
class PurgeConsentRecordsCommand extends Command
{
    protected $signature = 'consent:purge';

    protected $description = 'Delete consent records older than their team\'s retention';

    private const int BATCH = 5_000;

    public function handle(): int
    {
        $total = 0;

        foreach (ConsentRecord::query()->withoutTeamScope()->distinct()->pluck('team_id') as $teamId) {
            $cutoff = now()->subMonthsNoOverflow(ConsentSetting::retentionMonths($teamId));

            do {
                $deleted = ConsentRecord::query()
                    ->withoutTeamScope()
                    ->where('team_id', $teamId)
                    ->where('created_at', '<', $cutoff)
                    ->limit(self::BATCH)
                    ->delete();
                $total += $deleted;
            } while ($deleted === self::BATCH);
        }

        $deletedTeams = ConsentSetting::query()->withoutTeamScope()
            ->whereNotIn('team_id', Team::query()->select('id'))
            ->pluck('team_id');

        foreach ($deletedTeams as $teamId) {
            if (! ConsentRecord::query()->withoutTeamScope()->where('team_id', $teamId)->exists()) {
                ConsentSetting::query()->withoutTeamScope()->where('team_id', $teamId)->delete();
            }
        }

        $this->components->info("Deleted {$total} consent record(s) past retention.");

        return self::SUCCESS;
    }
}
