<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use App\Actions\Consent\RollUpConsentRecords;
use App\Console\Commands\RollUpConsentRecordsCommand;
use App\Models\ConsentRecord;
use App\Models\ConsentSetting;
use App\Models\Project;
use App\Models\Team;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Kit\Reactive\Invalidation\Invalidate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(RollUpConsentRecords::class)]
#[CoversClass(RollUpConsentRecordsCommand::class)]
final class RollupTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->travelTo('2026-11-28 12:00:00');
        $this->project = Project::factory()->create(['team_id' => Team::factory()->create()->id]);
    }

    #[Test]
    public function a_day_is_counted_once_per_dimension(): void
    {
        $this->record(['analytics' => true, 'functional' => true, 'marketing' => true], ['region' => 'DE', 'browser' => 'Firefox']);
        $this->record(['analytics' => true, 'functional' => true, 'marketing' => true], ['region' => 'DE', 'browser' => 'Chrome', 'gpc' => true]);
        $this->record(['analytics' => false, 'functional' => true, 'marketing' => false], ['region' => 'AT', 'browser' => 'Chrome']);
        $this->record(['analytics' => false, 'functional' => false, 'marketing' => false], ['region' => null, 'browser' => 'Safari', 'mode' => 'opt-out', 'gpc' => true]);

        $this->artisan('consent:rollup --lag=0')->expectsOutputToContain('Counted 4 consent record(s)')->assertSuccessful();

        // dimension, segment => records, accepted everything, rejected everything, with GPC
        $this->assertSame([
            'browser Chrome' => [2, 1, 0, 1],
            'browser Firefox' => [1, 1, 0, 0],
            'browser Safari' => [1, 0, 1, 1],
            'category analytics' => [4, 2, 2, 2],
            'category functional' => [4, 3, 1, 2],
            'category marketing' => [4, 2, 2, 2],
            'mode opt-in' => [3, 2, 0, 1],
            'mode opt-out' => [1, 0, 1, 1],
            'region ' => [1, 0, 1, 1],
            'region AT' => [1, 0, 0, 0],
            'region DE' => [2, 2, 0, 1],
            'total ' => [4, 2, 1, 2],
        ], $this->stats('2026-11-28'));
        Queue::assertPushed(Invalidate::class, 1);
    }

    #[Test]
    public function a_service_accepted_on_its_own_is_neither_everything_nor_nothing(): void
    {
        $this->record(['functional' => false]);
        $this->record(['functional' => false], ['services' => ['youtube']]);

        $this->artisan('consent:rollup --lag=0')->assertSuccessful();

        $stats = $this->stats('2026-11-28');
        $this->assertSame([2, 0, 1, 0], $stats['total ']);
        $this->assertSame([2, 0, 2, 0], $stats['category functional'], 'a category counts as accepted when all of it was');
    }

    #[Test]
    public function lag_zero_counts_a_record_written_in_the_current_second(): void
    {
        $this->travelTo('2026-11-28 12:00:00.400');
        $this->record(at: '2026-11-28 12:00:00');

        $this->artisan('consent:rollup --lag=0')->expectsOutputToContain('Counted 1 consent record(s)')->assertSuccessful();
        Sleep::assertSleptTimes(1);
        $this->assertSame('2026-11-28 12:00:01', RollUpConsentRecords::countedUntil()?->toDateTimeString());
    }

    #[Test]
    public function every_record_is_counted_exactly_once_across_runs_and_days(): void
    {
        $this->record(at: '2026-08-01 23:59:59');
        $this->record(at: '2026-08-02 00:00:00');
        $this->record(at: '2026-11-28 11:00:00');
        // Inside the lag: left for the next run.
        $this->record(at: '2026-11-28 11:59:30');

        $this->artisan('consent:rollup')->expectsOutputToContain('Counted 3 consent record(s)')->assertSuccessful();
        $this->artisan('consent:rollup')->expectsOutputToContain('Counted 0 consent record(s)')->assertSuccessful();
        $this->assertSame(['2026-08-01' => 1, '2026-08-02' => 1, '2026-11-28' => 1], $this->totals());
        $this->assertSame('2026-11-28 11:59:00', RollUpConsentRecords::countedUntil()?->toDateTimeString());

        // A later run adds to the day it already started.
        $this->travelTo('2026-11-28 12:05:00');
        $this->record(at: '2026-11-28 12:03:00');
        $this->artisan('consent:rollup')->expectsOutputToContain('Counted 2 consent record(s)')->assertSuccessful();
        $this->assertSame(['2026-08-01' => 1, '2026-08-02' => 1, '2026-11-28' => 3], $this->totals());

        // Counting everything again ends on the same numbers.
        $this->artisan('consent:rollup --rebuild')->expectsOutputToContain('Counted 5 consent record(s)')->assertSuccessful();
        $this->assertSame(['2026-08-01' => 1, '2026-08-02' => 1, '2026-11-28' => 3], $this->totals());
    }

    #[Test]
    public function statistics_go_with_their_project_and_its_records_stay(): void
    {
        $gone = Project::factory()->create(['team_id' => $this->project->team_id]);
        $this->record();
        $this->record(project: $gone);
        $this->artisan('consent:rollup --lag=0')->assertSuccessful();
        $this->assertSame(2, DB::table('consent_daily_stats')->where('dimension', 'total')->count());

        $gone->delete();

        $this->assertSame([$this->project->id], DB::table('consent_daily_stats')->distinct()->pluck('project_id')->all());
        $this->assertSame(2, ConsentRecord::query()->withoutTeamScope()->count());

        // A rebuild leaves the deleted project's records out.
        $this->artisan('consent:rollup --rebuild --lag=0')->expectsOutputToContain('Counted 1 consent record(s)')->assertSuccessful();
    }

    #[Test]
    public function the_purge_drops_statistics_past_the_teams_retention(): void
    {
        $settings = new ConsentSetting(['retention_months' => 1]);
        $settings->team_id = $this->project->team_id;
        $settings->save();

        $this->record(at: '2026-10-27 12:00:00');
        $this->record(at: '2026-10-28 13:00:00');
        $this->record(at: '2026-10-29 00:00:00');
        $this->artisan('consent:rollup --lag=0')->assertSuccessful();

        $this->artisan('consent:purge')->assertSuccessful();

        // The cutoff is 28 October 12:00: that day is partly deleted, so its count goes too.
        $this->assertSame(['2026-10-29' => 1], $this->totals());
        $this->assertSame(2, ConsentRecord::query()->withoutTeamScope()->count());
    }

    #[Test]
    public function it_is_scheduled_every_five_minutes(): void
    {
        $events = array_values(array_filter(
            app(Schedule::class)->events(),
            fn (Event $event): bool => str_contains((string) $event->command, 'consent:rollup'),
        ));

        $this->assertCount(1, $events);
        $this->assertSame('*/5 * * * *', $events[0]->expression);
    }

    /**
     * @param  array<string, bool>  $choices
     * @param  array<string, mixed>  $attributes
     */
    private function record(array $choices = ['analytics' => true], array $attributes = [], ?string $at = null, ?Project $project = null): void
    {
        ConsentRecord::factory()->choosing($choices)->create([
            'project_id' => ($project ?? $this->project)->id,
            'created_at' => $at ?? '2026-11-28 10:00:00',
            ...$attributes,
        ]);
    }

    /**
     * @return array<string, array{int, int, int, int}>
     */
    private function stats(string $day): array
    {
        return DB::table('consent_daily_stats')
            ->where('project_id', $this->project->id)
            ->whereDate('day', $day)
            ->orderBy('dimension')
            ->orderBy('segment')
            ->get()
            ->mapWithKeys(fn (object $row): array => ["{$row->dimension} {$row->segment}" => [(int) $row->records, (int) $row->accepted, (int) $row->rejected, (int) $row->gpc]])
            ->all();
    }

    /**
     * @return array<string, int>
     */
    private function totals(): array
    {
        return DB::table('consent_daily_stats')
            ->where('dimension', 'total')
            ->orderBy('day')
            ->get()
            ->mapWithKeys(fn (object $row): array => [substr((string) $row->day, 0, 10) => (int) $row->records])
            ->all();
    }
}
