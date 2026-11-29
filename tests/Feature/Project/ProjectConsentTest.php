<?php

declare(strict_types=1);

namespace Tests\Feature\Project;

use App\Enums\ClientRights;
use App\Models\ConsentRecord;
use App\Models\Project;
use App\Queries\Project\ListProjectConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(ListProjectConsent::class)]
final class ProjectConsentTest extends TestCase
{
    use PublishesProjects;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-28 12:00:00');
    }

    #[Test]
    public function it_lists_the_projects_with_the_most_records_and_the_period_before(): void
    {
        $this->createAndActAs(role: 'member');
        $busy = $this->projectFor(ClientRights::ReadOnly);
        $quiet = $this->projectFor(ClientRights::ReadOnly);
        $this->projectFor(ClientRights::ReadOnly);

        $this->record($busy, true, '2026-11-28 10:00:00');
        $this->record($busy, false, '2026-11-28 10:00:00');
        $this->record($busy, true, '2026-11-22 10:00:00');
        $this->record($busy, false, '2026-11-21 10:00:00');
        $this->record($quiet, true, '2026-11-27 10:00:00');
        $this->artisan('consent:rollup --lag=0')->assertSuccessful();

        $this->consent(['days' => 7])
            ->assertOk()
            // The third project has no records in either period.
            ->assertJsonCount(2, 'result')
            ->assertJsonPath('result.0', [
                'accepted' => 2,
                'clientName' => $busy->client->name,
                'previousRecords' => 1,
                'previousRejected' => 1,
                'projectId' => $busy->id,
                'projectName' => $busy->name,
                'records' => 3,
                'rejected' => 1,
                'trend' => [1, 0, 0, 0, 0, 0, 2],
            ])
            ->assertJsonPath('result.1.projectId', $quiet->id);

        // A year is drawn in thirty steps.
        $this->consent(['days' => 365])->assertOk()->assertJsonCount(30, 'result.0.trend')->assertJsonPath('result.0.trend.29', 4);
    }

    #[Test]
    public function it_lists_the_ten_largest_or_all_of_them(): void
    {
        $this->createAndActAs(role: 'member');
        foreach (range(1, 11) as $ignored) {
            $this->record($this->projectFor(ClientRights::ReadOnly), true, '2026-11-28 10:00:00');
        }
        $this->artisan('consent:rollup --lag=0')->assertSuccessful();

        $this->consent()->assertOk()->assertJsonCount(10, 'result');
        $this->consent(['all' => true])->assertOk()->assertJsonCount(11, 'result');
    }

    #[Test]
    public function a_clients_person_sees_their_own_clients_projects_only(): void
    {
        $this->createAndActAs(role: 'owner');
        $ours = $this->projectFor(ClientRights::ReadOnly);
        $theirs = $this->projectFor(ClientRights::ReadOnly);
        $this->record($ours, true, '2026-11-28 10:00:00');
        $this->record($theirs, true, '2026-11-28 10:00:00');
        $this->artisan('consent:rollup --lag=0')->assertSuccessful();

        $this->consent()->assertJsonCount(2, 'result');
        $this->consent(['clientId' => $theirs->client_id])->assertJsonPath('result.*.projectId', [$theirs->id]);

        $this->actingAs($this->clientPerson($ours->client));

        $this->consent(['clientId' => $ours->client_id])->assertOk()->assertJsonPath('result.*.projectId', [$ours->id]);
        $this->consent()->assertForbidden();
        $this->consent(['clientId' => $theirs->client_id])->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $args
     * @return TestResponse<JsonResponse>
     */
    private function consent(array $args = []): TestResponse
    {
        return $this->postJson('/rq/subscribe', ['query' => 'projects.consent', 'args' => $args]);
    }

    private function record(Project $project, bool $accepted, string $at): void
    {
        ConsentRecord::factory()->choosing(['analytics' => $accepted])->create(['project_id' => $project->id, 'created_at' => $at]);
    }
}
