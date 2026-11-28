<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use App\Console\Commands\PurgeConsentRecordsCommand;
use App\Models\ConsentRecord;
use App\Models\ConsentSettings;
use App\Models\Project;
use App\Models\Team;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(PurgeConsentRecordsCommand::class)]
final class PurgeTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_scheduled_job_purges_records_past_each_teams_retention(): void
    {
        $this->travelTo('2030-06-15 02:59:00');
        $defaults = Project::factory()->create(['team_id' => Team::factory()->create()->id]);
        $short = Project::factory()->create(['team_id' => Team::factory()->create()->id]);
        $settings = new ConsentSettings(['retention_months' => 12]);
        $settings->team_id = $short->team_id;
        $settings->save();

        $record = fn (Project $project, string $at): string => ConsentRecord::factory()->create(['project_id' => $project->id, 'created_at' => $at])->id;
        $kept = [
            $record($defaults, '2027-06-15 03:00:01'),
            $record($short, '2029-06-15 03:00:01'),
            $record($short, '2030-06-15 02:58:00'),
        ];
        $record($defaults, '2027-06-15 02:59:59');
        $record($defaults, '2026-01-01 00:00:00');
        $record($short, '2029-06-15 02:59:59');

        // schedule:run starts each command as a process of its own, which
        // cannot see this test's database, so the test asks the schedule
        // what is due and runs that here.
        $this->assertSame([], $this->duePurges());

        $this->travelTo('2030-06-15 03:00:00');
        $due = $this->duePurges();
        $this->assertCount(1, $due);
        $this->artisan('consent:purge')->assertSuccessful();

        $this->assertEqualsCanonicalizing($kept, ConsentRecord::query()->withoutTeamScope()->pluck('id')->all());
    }

    /**
     * The consent:purge events the scheduler would run now.
     *
     * @return list<Event>
     */
    private function duePurges(): array
    {
        return array_values(array_filter(
            app(Schedule::class)->dueEvents($this->app)->all(),
            fn (Event $event): bool => str_contains((string) $event->command, 'consent:purge') && $event->filtersPass($this->app),
        ));
    }

    #[Test]
    public function it_works_through_more_records_than_one_batch(): void
    {
        $this->travelTo('2030-06-15 03:00:00');
        $project = Project::factory()->create(['team_id' => Team::factory()->create()->id]);
        ConsentRecord::factory()->count(5_003)->create(['project_id' => $project->id, 'team_id' => $project->team_id, 'created_at' => '2020-01-01 00:00:00']);
        ConsentRecord::factory()->create(['project_id' => $project->id, 'team_id' => $project->team_id]);

        $this->artisan('consent:purge')->expectsOutputToContain('Deleted 5003 consent record(s)')->assertSuccessful();

        $this->assertSame(1, ConsentRecord::query()->withoutTeamScope()->count());
    }
}
