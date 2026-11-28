<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ConsentRecord;
use App\Models\ConsentSettings;
use App\Models\Team;
use Illuminate\Console\Command;

/**
 * Deletes consent records past their team's retention (consent model,
 * consent records). Scheduled daily; on a shared host the cron line's
 * `schedule:run` runs it. Deletes in batches, so a first run over years of
 * records never holds one long lock on the table the beacon writes to.
 */
class PurgeConsentRecordsCommand extends Command
{
    protected $signature = 'consent:purge';

    protected $description = 'Delete consent records older than their team\'s retention';

    private const int BATCH = 5_000;

    public function handle(): int
    {
        $total = 0;

        foreach (Team::query()->pluck('id') as $teamId) {
            $cutoff = now()->subMonthsNoOverflow(ConsentSettings::retentionMonths($teamId));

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

        $this->components->info("Deleted {$total} consent record(s) past retention.");

        return self::SUCCESS;
    }
}
