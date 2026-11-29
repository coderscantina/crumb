<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use App\Enums\ClientRights;
use App\Models\Category;
use App\Models\ConsentRecord;
use App\Models\Project;
use App\Queries\ConsentRecord\ConsentRecordStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(ConsentRecordStats::class)]
final class StatsTest extends TestCase
{
    use PublishesProjects;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-28 12:00:00');
    }

    #[Test]
    public function it_counts_the_period_per_day_and_per_category_next_to_the_period_before(): void
    {
        $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);
        Category::factory()->create(['project_id' => $project->id, 'key' => 'newsletter', 'name' => 'Newsletter', 'position' => 9]);

        $this->record($project, ['analytics' => true, 'functional' => true, 'marketing' => true], '2026-11-27 12:00:00');
        $this->record($project, ['analytics' => false, 'functional' => true, 'marketing' => false], '2026-11-27 13:00:00', ['gpc' => true]);
        $this->record($project, ['analytics' => false, 'functional' => false, 'marketing' => false, 'newsletter' => true], '2026-11-28 09:00:00');
        // The week before, and another project: not in this period.
        $this->record($project, ['analytics' => true, 'functional' => true, 'marketing' => true], '2026-11-20 12:00:00');
        $this->record($this->projectFor(ClientRights::ReadOnly), ['analytics' => true], '2026-11-27 12:00:00');
        $this->artisan('consent:rollup --lag=0')->assertSuccessful();

        $this->stats(['projectId' => $project->id, 'days' => 7])
            ->assertOk()
            ->assertJsonPath('result.from', '2026-11-22')
            ->assertJsonPath('result.countedUntil', '2026-11-28T12:00:01+00:00')
            ->assertJsonPath('result.current.records', [0, 0, 0, 0, 0, 2, 1])
            ->assertJsonPath('result.current.accepted', [0, 0, 0, 0, 0, 1, 0])
            ->assertJsonPath('result.current.rejected', [0, 0, 0, 0, 0, 0, 0])
            ->assertJsonPath('result.current.gpc', [0, 0, 0, 0, 0, 1, 0])
            ->assertJsonPath('result.previous.records', [0, 0, 0, 0, 0, 1, 0])
            ->assertJsonPath('result.previous.accepted', [0, 0, 0, 0, 0, 1, 0])
            ->assertJsonPath('result.categories', [
                $this->segment('functional', 3, 2, 1, 1, 1, 0),
                $this->segment('analytics', 3, 1, 2, 1, 1, 0),
                $this->segment('marketing', 3, 1, 2, 1, 1, 0),
                $this->segment('newsletter', 1, 1, 0, 0, 0, 0, 'Newsletter'),
            ]);

        $this->stats(['projectId' => $project->id, 'days' => 30])
            ->assertOk()
            ->assertJsonPath('result.from', '2026-10-30')
            ->assertJsonCount(30, 'result.current.records')
            ->assertJsonPath('result.current.records.21', 1);
    }

    #[Test]
    public function it_splits_the_period_by_mode_region_and_browser_largest_first(): void
    {
        $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);

        $this->record($project, ['analytics' => true], attributes: ['region' => 'DE', 'browser' => 'Chrome']);
        $this->record($project, ['analytics' => false], attributes: ['region' => 'DE', 'browser' => 'Safari']);
        $this->record($project, ['analytics' => false], attributes: ['region' => 'US-CA', 'browser' => 'Chrome', 'mode' => 'opt-out']);
        $this->record($project, ['analytics' => true], attributes: ['region' => null, 'browser' => 'Chrome']);
        $this->artisan('consent:rollup --lag=0')->assertSuccessful();

        $this->stats(['projectId' => $project->id, 'days' => 30])
            ->assertOk()
            ->assertJsonPath('result.modes', [$this->segment('opt-in', 3, 2, 1), $this->segment('opt-out', 1, 0, 1)])
            ->assertJsonPath('result.regions', [$this->segment('DE', 2, 1, 1), $this->segment('', 1, 1, 0), $this->segment('US-CA', 1, 0, 1)])
            ->assertJsonPath('result.browsers', [$this->segment('Chrome', 3, 2, 1), $this->segment('Safari', 1, 0, 1)]);
    }

    #[Test]
    public function a_client_and_the_team_add_their_projects_up(): void
    {
        $this->createAndActAs(role: 'member');
        $first = $this->projectFor(ClientRights::ReadOnly);
        $second = Project::factory()->create(['team_id' => $first->team_id, 'client_id' => $first->client_id]);
        $other = $this->projectFor(ClientRights::ReadOnly);

        $this->record($first, ['analytics' => true]);
        $this->record($second, ['analytics' => false]);
        $this->record($other, ['analytics' => true]);
        $this->artisan('consent:rollup --lag=0')->assertSuccessful();

        $this->stats(['clientId' => $first->client_id, 'days' => 7])->assertOk()->assertJsonPath('result.current.records.6', 2)->assertJsonPath('result.current.rejected.6', 1);
        $this->stats(['days' => 7])->assertOk()->assertJsonPath('result.current.records.6', 3)->assertJsonPath('result.current.accepted.6', 2);
    }

    #[Test]
    public function only_the_listed_periods_are_offered(): void
    {
        $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);

        $this->stats(['projectId' => $project->id, 'days' => 10_000])->assertUnprocessable();
    }

    /**
     * @param  array<string, mixed>  $args
     * @return TestResponse<JsonResponse>
     */
    private function stats(array $args): TestResponse
    {
        return $this->postJson('/rq/subscribe', ['query' => 'consentRecords.stats', 'args' => $args]);
    }

    /**
     * @param  array<string, bool>  $choices
     * @param  array<string, mixed>  $attributes
     */
    private function record(Project $project, array $choices, string $at = '2026-11-28 10:00:00', array $attributes = []): void
    {
        ConsentRecord::factory()->choosing($choices)->create(['project_id' => $project->id, 'created_at' => $at, ...$attributes]);
    }

    /**
     * @return array<string, int|string|null>
     */
    private function segment(string $segment, int $records, int $accepted, int $rejected, int $previousRecords = 0, int $previousAccepted = 0, int $previousRejected = 0, ?string $name = null): array
    {
        return [
            'accepted' => $accepted,
            'name' => $name,
            'previousAccepted' => $previousAccepted,
            'previousRecords' => $previousRecords,
            'previousRejected' => $previousRejected,
            'records' => $records,
            'rejected' => $rejected,
            'segment' => $segment,
        ];
    }
}
