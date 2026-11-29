<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use App\Enums\ClientRights;
use App\Models\ConsentRecord;
use App\Models\Project;
use App\Queries\ConsentRecord\ListConsentRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(ListConsentRecord::class)]
final class ListRecordsTest extends TestCase
{
    use PublishesProjects;
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $args
     * @return TestResponse<JsonResponse>
     */
    private function list(Project $project, array $args = []): TestResponse
    {
        return $this->postJson('/rq/subscribe', ['query' => 'consentRecords.list', 'args' => ['projectId' => $project->id, ...$args]]);
    }

    #[Test]
    public function a_project_lists_its_latest_records_a_page_at_a_time(): void
    {
        $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);
        $other = $this->projectFor(ClientRights::ReadOnly);
        foreach (range(1, ListConsentRecord::PER_PAGE + 2) as $minute) {
            ConsentRecord::factory()->create(['project_id' => $project->id, 'created_at' => now()->subMinutes($minute)]);
        }
        ConsentRecord::factory()->create(['project_id' => $other->id]);
        $newest = ConsentRecord::query()->where('project_id', $project->id)->orderByDesc('created_at')->firstOrFail();

        $this->list($project)->assertOk()
            ->assertJsonCount(ListConsentRecord::PER_PAGE, 'result.data')
            ->assertJsonPath('result.data.0.id', $newest->id)
            ->assertJsonPath('result.data.0.ip', '203.0.113.0')
            ->assertJsonPath('result.hasMore', true);
        $this->list($project, ['page' => 2])->assertOk()->assertJsonCount(2, 'result.data')->assertJsonPath('result.hasMore', false);
    }

    #[Test]
    public function it_narrows_by_days_outcome_and_region(): void
    {
        $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);
        $all = ConsentRecord::factory()->create(['project_id' => $project->id, 'created_at' => '2026-11-01 08:00:00', 'region' => 'AT']);
        $none = ConsentRecord::factory()->choosing(['analytics' => false, 'marketing' => false])->create(['project_id' => $project->id, 'created_at' => '2026-11-02 09:00:00', 'region' => 'US-CA']);
        $some = ConsentRecord::factory()->choosing(['analytics' => true, 'marketing' => false])->create(['project_id' => $project->id, 'created_at' => '2026-11-03 23:59:59']);
        $ids = fn (array $args): array => array_column($this->list($project, $args)->assertOk()->json('result.data'), 'id');

        $this->assertSame([$all->id], $ids(['outcome' => 'accepted']));
        $this->assertSame([$none->id], $ids(['outcome' => 'rejected']));
        $this->assertSame([$some->id], $ids(['outcome' => 'partial']));
        $this->assertSame([$none->id], $ids(['region' => 'US-CA']));
        $this->assertSame([$some->id], $ids(['region' => 'none']));
        $this->assertSame([$some->id, $none->id], $ids(['from' => '2026-11-02', 'to' => '2026-11-03']));
        $this->list($project, ['from' => '2026-11-03', 'to' => '2026-11-01'])->assertUnprocessable();
        $this->list($project, ['region' => "AT' or 1=1"])->assertUnprocessable();
    }

    #[Test]
    public function a_clients_person_browses_their_own_clients_projects_only(): void
    {
        $this->createAndActAs(role: 'owner');
        $ours = $this->projectFor(ClientRights::ReadOnly);
        $theirs = $this->projectFor(ClientRights::ReadOnly);
        ConsentRecord::factory()->create(['project_id' => $ours->id]);
        ConsentRecord::factory()->create(['project_id' => $theirs->id]);

        $this->actingAs($this->clientPerson($ours->client));

        $this->list($ours)->assertOk()->assertJsonCount(1, 'result.data');
        $this->list($theirs)->assertForbidden();
    }
}
