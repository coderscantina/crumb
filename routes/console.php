<?php

declare(strict_types=1);

use App\Actions\Hosted\ReportQueueDepth;
use App\Support\Hosted;
use App\Support\HostingMode;
use Illuminate\Support\Facades\Schedule;

// A scheduler in its own container touches this file every minute; the container's health check reads its age
// (deploy/aws/app.yaml). First in the list, so a long command in the same run never holds it back.
if (! HostingMode::current()->isShared()) {
    Schedule::call(fn () => touch(storage_path('framework/schedule-heartbeat')))->everyMinute()->name('heartbeat');
}

Schedule::command('invites:prune')->daily();
Schedule::command('notifications:prune')->daily();
Schedule::command('reactive:gc')->everyFifteenMinutes();
// Audit entries past their retention and old webhook deliveries.
Schedule::command('model:prune')->daily();
// Consent records past their team's retention (docs/consent-records.md).
Schedule::command('consent:purge')->dailyAt('03:00')->withoutOverlapping(60);
// New records into the daily statistics the dashboard reads; each run counts
// what arrived since the last one.
Schedule::command('consent:rollup')->everyFiveMinutes()->withoutOverlapping(30);
// The monthly DB-IP file, once an operator has fetched the first one.
Schedule::command('geo:download')->monthlyOn(4, '04:00')
    ->when(fn (): bool => is_file((string) config('crumb.geo.database')));
// The database cache keeps expired rows, among them the consent endpoint's
// per-network counters, until something deletes them.
Schedule::command('cache:prune-database')->hourly()
    ->when(fn (): bool => config('cache.stores.'.config('cache.default').'.driver') === 'database');

// The IAB Global Vendor List; the command asks IAB only once the cached
// copy has expired, and never while TCF is off (docs/tcf.md).
Schedule::command('tcf:sync')->hourly();

// Newer minor and patch catalogue versions for services that update
// automatically. Patches publish by themselves when nothing else waits (0027).
Schedule::command('catalog:update')->hourly()->withoutOverlapping(30);

// Weekly cookie scans (milestone 06). Hourly, so a project is scanned within
// an hour of its week running out.
Schedule::command('scans:schedule')->hourly();
// The weekly scan report for everyone who asked for one, Monday morning.
Schedule::command('scans:reports')->weeklyOn(1, '07:00');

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

// Hosted crumb: queue depth for the CloudWatch alarm, one line per queue on
// the scheduler's stdout in the embedded metric format (docs/hosted.md).
if (Hosted::enabled() && ! HostingMode::current()->isShared()) {
    Schedule::call(new ReportQueueDepth)->everyMinute()->name('queue-depth');
}
