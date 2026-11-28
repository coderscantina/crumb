<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use App\Enums\ClientRights;
use App\Models\Category;
use App\Models\ConsentRecord;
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
}
