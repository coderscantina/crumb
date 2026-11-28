<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Consent\RollUpConsentRecords;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Counts new consent records into the daily statistics. Scheduled every five
 * minutes; on a shared host the cron line's `schedule:run` runs it. The
 * first run counts every record there is, a day at a time.
 */
class RollUpConsentRecordsCommand extends Command
{
    protected $signature = 'consent:rollup
        {--lag=60 : Seconds to stay behind the clock, so a beacon still being written is not skipped}
        {--rebuild : Empty the statistics and count every record again}';

    protected $description = 'Count new consent records into the daily statistics';

    public function handle(RollUpConsentRecords $rollup): int
    {
        if ($this->option('rebuild')) {
            $rollup->reset();
        }

        $counted = $rollup->execute(CarbonImmutable::now()->startOfSecond()->subSeconds(max(0, (int) $this->option('lag'))));

        $this->components->info("Counted {$counted} consent record(s) into the daily statistics.");

        return self::SUCCESS;
    }
}
