<?php

declare(strict_types=1);

use App\Support\HostingMode;
use Illuminate\Support\Facades\Schedule;

Schedule::command('invites:prune')->daily();
Schedule::command('notifications:prune')->daily();
Schedule::command('reactive:gc')->everyFifteenMinutes();
// Audit entries past their retention and old webhook deliveries.
Schedule::command('model:prune')->daily();
// Weekly cookie scans (milestone 06). Hourly, so a project is scanned within
// an hour of its week running out.
Schedule::command('scans:schedule')->hourly();

// Shared-host mode has no Horizon: the cron line that runs `schedule:run`
// every minute also drains the database queue, then exits before the next
// minute starts. docs/shared-host.md.
if (HostingMode::current()->isShared()) {
    // A string, not an option array: the scheduler turns a `true` flag into
    // `--stop-when-empty=1`, which queue:work refuses.
    $queues = config('reactive.queue', 'reactive').',default';
    Schedule::command("queue:work --queue={$queues} --stop-when-empty --max-time=50 --tries=3")
        ->everyMinute()
        ->withoutOverlapping(5);
}
