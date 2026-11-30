<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Consent\RollUpConsentRecords;
use App\Models\ConsentRecord;
use App\Models\ConsentSetting;
use App\Models\Team;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Deletes consent records past their team's retention (consent model,
 * consent records). Scheduled daily; on a shared host the cron line's
 * `schedule:run` runs it. Deletes in batches, so a first run over years of
 * records never holds one long lock on the table the beacon writes to.
 *
 * Records outlive their project and team (decision 0016), so the purge goes
 * by the team ids the records carry, and a deleted team's settings row keeps
 * its retention until its last record is gone. The daily statistics follow
 * the same retention. Test environments' records go after 30 days (0026).
 */
class PurgeConsentRecordsCommand extends Command
{
    protected $signature = 'consent:purge';

    protected $description = 'Delete consent records older than their team\'s retention';

    private const int BATCH = 5_000;

    public function handle(): int
    {
        $total = 0;

        do {
            $deleted = ConsentRecord::query()
                ->withoutTeamScope()
                ->where('test', true)
                ->where('created_at', '<', now()->subDays(ConsentRecord::TEST_RETENTION_DAYS))
                ->limit(self::BATCH)
                ->delete();
            $total += $deleted;
        } while ($deleted === self::BATCH);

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

            // The statistics hold nothing the records no longer do: the day
            // the cutoff falls into goes too, since part of it is deleted.
            DB::table(RollUpConsentRecords::TABLE)->where('team_id', $teamId)->where('day', '<=', $cutoff->toDateString())->delete();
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
