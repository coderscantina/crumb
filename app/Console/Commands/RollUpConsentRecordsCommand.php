<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Consent\RollUpConsentRecords;
use Carbon\CarbonImmutable;
use Illuminate\Support\Sleep;
use Illuminate\Console\Command;

/**
 * Counts new consent records into the daily statistics. Scheduled every five
 * minutes; on a shared host the cron line's `schedule:run` runs it. The
 * first run counts every record there is, a day at a time.
 */
class RollUpConsentRecordsCommand extends Command
{
    protected $signature = 'consent:rollup
        {--lag=60 : Seconds to stay behind the clock, so a beacon still being written is not skipped. 0 counts the current second too, after waiting for it to end}
        {--rebuild : Empty the statistics and count every record again}';

    protected $description = 'Count new consent records into the daily statistics';

    public function handle(RollUpConsentRecords $rollup): int
    {
        if ($this->option('rebuild')) {
            $rollup->reset();
        }

        $lag = max(0, (int) $this->option('lag'));
        $until = CarbonImmutable::now()->startOfSecond()->subSeconds($lag);

        // Scripts and tests read statistics right after their last beacon,
        // often within the same second: wait for that second to end and count it.
        if ($lag === 0) {
            $until = $until->addSecond();
            Sleep::until($until);
        }

        $counted = $rollup->execute($until);

        $this->components->info("Counted {$counted} consent record(s) into the daily statistics.");

        return self::SUCCESS;
    }
}
