<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use App\Enums\ClientRights;
use App\Enums\PublicationStatus;
use App\Models\Category;
use App\Models\ConsentRecord;
use App\Models\Experiment;
use App\Models\Project;
use App\Models\Publication;
use App\Queries\ConsentRecord\ConsentRecordStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(ConsentRecordStats::class)]
final class StatsTest extends TestCase
{
    use PublishesProjects;
    use RefreshDatabase;

    #[Test]
    public function it_counts_accepts_and_rejects_per_category_in_the_period(): void
    {
        $this->travelTo('2026-11-28 12:00:00');
        $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);
        Category::factory()->create(['project_id' => $project->id, 'key' => 'newsletter', 'name' => 'Newsletter', 'position' => 9]);
        $record = fn (array $choices, string $at = '2026-11-27 12:00:00') => ConsentRecord::factory()->choosing($choices)->create(['project_id' => $project->id, 'created_at' => $at]);

        $record(['analytics' => true, 'functional' => true, 'marketing' => true]);
        $record(['analytics' => false, 'functional' => true, 'marketing' => false]);
        $record(['analytics' => false, 'functional' => false, 'marketing' => false, 'newsletter' => true]);
        // Before the period and in another project: not counted.
        $record(['analytics' => true, 'functional' => true, 'marketing' => true], '2026-10-01 12:00:00');
        ConsentRecord::factory()->create();

        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.stats', 'args' => ['projectId' => $project->id, 'days' => 30]])
            ->assertOk()
            ->assertJsonPath('result.total', 3)
            ->assertJsonPath('result.since', '2026-10-29T12:00:00+00:00')
            ->assertJsonPath('result.categories', [
                ['accepted' => 2, 'key' => 'functional', 'name' => null, 'rejected' => 1],
                ['accepted' => 1, 'key' => 'analytics', 'name' => null, 'rejected' => 2],
                ['accepted' => 1, 'key' => 'marketing', 'name' => null, 'rejected' => 2],
                ['accepted' => 1, 'key' => 'newsletter', 'name' => 'Newsletter', 'rejected' => 0],
            ]);

        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.stats', 'args' => ['projectId' => $project->id, 'days' => 365]])
            ->assertOk()
            ->assertJsonPath('result.total', 4);
    }

    #[Test]
    public function only_the_listed_periods_are_offered(): void
    {
        $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);

        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.stats', 'args' => ['projectId' => $project->id, 'days' => 10_000]])->assertUnprocessable();
    }

    /**
     * A project whose version 1 ran no experiment and version 2 ran a started one.
     *
     * @return array{Project, Experiment}
     */
    private function experimentProject(): array
    {
        $this->travelTo('2026-11-28 12:00:00');
        $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);
        $experiment = new Experiment(['project_id' => $project->id, 'split' => 50, 'theme' => ['layout' => 'bar', 'position' => 'top', 'tokens' => []], 'texts' => []]);
        $experiment->team_id = $project->team_id;
        $experiment->started_at = now()->subDays(40);
        $experiment->save();

        foreach ([1 => null, 2 => $experiment->id] as $version => $ran) {
            $publication = new Publication(['project_id' => $project->id, 'status' => PublicationStatus::Published, 'config' => (object) [], 'locales' => (object) [], 'scope' => []]);
            $publication->team_id = $project->team_id;
            $publication->config_version = $version;
            $publication->scope_version = 1;
            $publication->experiment_id = $ran;
            $publication->save();
        }

        return [$project, $experiment];
    }

    #[Test]
    public function an_experiment_counts_the_first_answers_per_variant_over_its_whole_run(): void
    {
        [$project, $experiment] = $this->experimentProject();
        $record = fn (array $choices, ?string $variant, int $version = 2) => ConsentRecord::factory()->choosing($choices)
            ->create(['project_id' => $project->id, 'config_version' => $version, 'variant' => $variant, 'created_at' => now()->subDays(35)]);

        $record(['functional' => true, 'analytics' => true, 'marketing' => true], 'a');
        $record(['functional' => false, 'analytics' => false, 'marketing' => false], 'a');
        $record(['functional' => true, 'analytics' => false, 'marketing' => false], 'a');
        $record(['functional' => true, 'analytics' => true, 'marketing' => true], 'b');
        // A later change of the same visitors, and a version without the experiment: not counted.
        $record(['functional' => true, 'analytics' => true, 'marketing' => true], null);
        $record(['functional' => true, 'analytics' => true, 'marketing' => true], null, 1);

        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.stats', 'args' => ['projectId' => $project->id, 'days' => 30]])
            ->assertOk()
            ->assertJsonPath('result.total', 0)
            ->assertJsonPath('result.experiment.id', $experiment->id)
            ->assertJsonPath('result.experiment.status', 'running')
            ->assertJsonPath('result.experiment.variants.0', [
                'acceptedAll' => 1, 'answers' => 3,
                'categories' => [
                    ['accepted' => 2, 'key' => 'functional', 'name' => null, 'rejected' => 1],
                    ['accepted' => 1, 'key' => 'analytics', 'name' => null, 'rejected' => 2],
                    ['accepted' => 1, 'key' => 'marketing', 'name' => null, 'rejected' => 2],
                ],
                'custom' => 1, 'rejectedAll' => 1, 'variant' => 'a',
            ])
            ->assertJsonPath('result.experiment.variants.1.answers', 1)
            ->assertJsonPath('result.experiment.variants.1.acceptedAll', 1)
            ->assertJsonPath('result.experiment.acceptAll', null)
            ->assertJsonPath('result.experiment.categories', ['analytics' => null, 'functional' => null, 'marketing' => null]);
    }

    #[Test]
    public function a_difference_is_significant_past_the_minimum_and_the_95_percent_bound(): void
    {
        [$project] = $this->experimentProject();
        $records = fn (int $count, string $variant, bool $analytics, bool $marketing) => ConsentRecord::factory()->count($count)
            ->choosing(['functional' => true, 'analytics' => $analytics, 'marketing' => $marketing])
            ->create(['project_id' => $project->id, 'team_id' => $project->team_id, 'config_version' => 2, 'variant' => $variant]);

        // Analytics 30 % against 60 % (z about 4.3), marketing and accept all
        // 30 % against 33 % (z about 0.5), functional 100 % on both.
        $records(30, 'a', true, true);
        $records(70, 'a', false, false);
        $records(33, 'b', true, true);
        $records(27, 'b', true, false);
        $records(40, 'b', false, false);

        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.stats', 'args' => ['projectId' => $project->id]])
            ->assertOk()
            ->assertJsonPath('result.experiment.minimum', 100)
            ->assertJsonPath('result.experiment.acceptAll', false)
            ->assertJsonPath('result.experiment.categories', ['analytics' => true, 'functional' => false, 'marketing' => false]);
    }
}
