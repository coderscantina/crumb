<?php

declare(strict_types=1);

namespace Tests\Feature\Project;

use App\Enums\ClientRights;
use App\Enums\ScanDriver;
use App\Enums\ScanStatus;
use App\Models\Project;
use App\Models\Scan;
use App\Queries\Project\ListActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(ListActivity::class)]
final class ActivityTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    #[Test]
    public function it_lists_publishes_and_ended_scans_newest_first(): void
    {
        $this->fakePublishing();
        $user = $this->createAndActAs(role: 'admin');
        $project = $this->projectFor(ClientRights::Edit);
        $project->update(['name' => 'Site', 'imprint_url' => 'https://example.com/imprint']);

        $this->travelTo('2026-11-01 09:00:00');
        $this->mutate('projects.publish', ['id' => $project->id])->assertOk();
        $this->travelTo('2026-11-02 09:00:00');
        $this->scan($project, ScanStatus::Done, 2);
        $this->travelTo('2026-11-03 09:00:00');
        $this->scan($project, ScanStatus::Failed);
        // Still running: not something that happened yet.
        $this->scan($project, ScanStatus::Running);

        $this->activity()
            ->assertOk()
            ->assertJsonCount(3, 'result')
            ->assertJsonPath('result.0', ['at' => '2026-11-03T09:00:00+00:00', 'by' => null, 'clientName' => $project->client->name, 'failed' => true, 'id' => Scan::query()->where('status', ScanStatus::Failed)->value('id'), 'projectId' => $project->id, 'projectName' => 'Site', 'type' => 'scan', 'version' => null, 'violations' => null])
            ->assertJsonPath('result.1.violations', 2)
            ->assertJsonPath('result.2.type', 'publish')
            ->assertJsonPath('result.2.version', 1)
            ->assertJsonPath('result.2.by', $user->name)
            ->assertJsonPath('result.2.at', '2026-11-01T09:00:00+00:00');
    }

    #[Test]
    public function a_clients_person_sees_their_own_clients_projects_only(): void
    {
        $this->createAndActAs(role: 'owner');
        $ours = $this->projectFor(ClientRights::ReadOnly);
        $theirs = $this->projectFor(ClientRights::ReadOnly);
        $this->scan($ours, ScanStatus::Done);
        $this->scan($theirs, ScanStatus::Done);

        $this->activity()->assertJsonCount(2, 'result');
        $this->activity(['clientId' => $theirs->client_id])->assertJsonPath('result.*.projectId', [$theirs->id]);

        $this->actingAs($this->clientPerson($ours->client));

        $this->activity(['clientId' => $ours->client_id])->assertOk()->assertJsonPath('result.*.projectId', [$ours->id]);
        $this->activity()->assertForbidden();
        $this->activity(['clientId' => $theirs->client_id])->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $args
     * @return TestResponse<JsonResponse>
     */
    private function activity(array $args = []): TestResponse
    {
        return $this->postJson('/rq/subscribe', ['query' => 'projects.activity', 'args' => $args]);
    }

    private function scan(Project $project, ScanStatus $status, int $violations = 0): void
    {
        Scan::query()->create([
            'project_id' => $project->id,
            'driver' => ScanDriver::Worker,
            'trigger' => Scan::MANUAL,
            'status' => $status,
            'finished_at' => $status->isOpen() ? null : now(),
            'violations' => $violations,
        ]);
    }
}
