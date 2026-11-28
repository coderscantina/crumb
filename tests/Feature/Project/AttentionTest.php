<?php

declare(strict_types=1);

namespace Tests\Feature\Project;

use App\Data\AttentionIssueData;
use App\Data\ListProjectsArgs;
use App\Enums\AttentionType;
use App\Enums\ClientRights;
use App\Enums\ScanDriver;
use App\Enums\ScanStatus;
use App\Models\InstallCheck;
use App\Models\Project;
use App\Models\Scan;
use App\Models\Service;
use App\Queries\Project\ListAttention;
use App\Support\CurrentTeam;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(ListAttention::class)]
final class AttentionTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakePublishing();
        $this->travelTo('2026-11-01 09:00:00');
    }

    #[Test]
    public function a_project_is_listed_with_every_reason_it_needs_someone_most_urgent_first(): void
    {
        $this->createAndActAs(role: 'admin');
        // German and English only: both are reviewed sources.
        $draft = $this->project('Draft', ClientRights::Edit);
        $healthy = $this->project('Healthy', ClientRights::Edit);
        $waiting = $this->project('Waiting', ClientRights::Approve);
        $broken = $this->project('Broken', ClientRights::Edit, ['locales' => ['de', 'en', 'fr']]);

        foreach ([$healthy, $waiting, $broken] as $project) {
            $this->mutate('projects.publish', ['id' => $project->id])->assertOk();
        }

        $this->travelTo('2026-11-20 09:00:00');
        $this->scan($healthy, violations: 0);
        $this->scan($broken, violations: 3);
        InstallCheck::query()->create(['project_id' => $broken->id, 'checked_at' => now(), 'results' => [
            ['domain' => 'a.example', 'status' => InstallCheck::FOUND],
            ['domain' => 'b.example', 'status' => InstallCheck::MISSING],
        ]]);
        Service::factory()->create(['project_id' => $broken->id]);

        $this->attention()
            ->assertOk()
            ->assertJsonPath('result.*.projectName', ['Broken', 'Waiting', 'Draft'])
            ->assertJsonPath('result.0.issues', [
                ['at' => '2026-11-20T09:00:00+00:00', 'count' => 3, 'type' => 'violations'],
                ['at' => '2026-11-20T09:00:00+00:00', 'count' => 1, 'type' => 'install'],
                ['at' => '2026-11-20T09:00:00+00:00', 'count' => null, 'type' => 'unpublished'],
                ['at' => null, 'count' => 1, 'type' => 'texts'],
            ])
            // The client has not approved, so nothing is live and nothing is scanned.
            ->assertJsonPath('result.1.issues', [['at' => '2026-11-01T09:00:00+00:00', 'count' => null, 'type' => 'approval']])
            ->assertJsonPath('result.2.issues', [['at' => null, 'count' => null, 'type' => 'draft']]);
    }

    #[Test]
    public function a_live_project_wants_a_scan_every_two_weeks(): void
    {
        $this->createAndActAs(role: 'admin');
        $project = $this->project('Site', ClientRights::Edit);
        $this->mutate('projects.publish', ['id' => $project->id])->assertOk();

        // Asked directly: a subscription is recomputed when a row changes,
        // not when time passes.
        $reasons = fn (): array => app(CurrentTeam::class)->run($project->team_id, fn (): array => array_map(
            fn (AttentionIssueData $issue): array => [$issue->type, $issue->at],
            (new ListAttention)->handle(new ListProjectsArgs)[0]->issues ?? [],
        ));

        $this->assertSame([[AttentionType::ScanMissing, null]], $reasons());

        $this->scan($project, violations: 0);
        $this->assertSame([], $reasons());

        $this->travelTo('2026-11-15 09:00:01');
        $this->assertSame([[AttentionType::ScanStale, '2026-11-01T09:00:00+00:00']], $reasons());

        $this->scan($project, ScanStatus::Failed);
        $this->assertSame([[AttentionType::ScanFailed, '2026-11-15T09:00:01+00:00']], $reasons());
    }

    #[Test]
    public function removing_a_service_counts_as_a_change_that_is_not_live(): void
    {
        $this->createAndActAs(role: 'admin');
        $project = $this->project('Site', ClientRights::Edit);
        $service = Service::factory()->create(['project_id' => $project->id]);
        $this->mutate('projects.publish', ['id' => $project->id])->assertOk();
        $this->scan($project, violations: 0);
        $this->attention()->assertJsonCount(0, 'result');

        $this->mutate('services.delete', ['id' => $service->id])->assertOk();

        $this->attention()->assertJsonPath('result.0.issues.*.type', ['unpublished']);
    }

    #[Test]
    public function a_clients_person_sees_their_own_clients_projects_only(): void
    {
        $this->createAndActAs(role: 'owner');
        $ours = $this->project('Ours', ClientRights::ReadOnly);
        $theirs = $this->project('Theirs', ClientRights::ReadOnly);

        $this->attention()->assertJsonPath('result.*.projectName', ['Ours', 'Theirs']);
        $this->attention(['clientId' => $ours->client_id])->assertJsonPath('result.*.projectName', ['Ours']);

        $this->actingAs($this->clientPerson($ours->client));

        $this->attention(['clientId' => $ours->client_id])->assertOk()->assertJsonPath('result.*.projectName', ['Ours']);
        $this->attention()->assertForbidden();
        $this->attention(['clientId' => $theirs->client_id])->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $args
     * @return TestResponse<JsonResponse>
     */
    private function attention(array $args = []): TestResponse
    {
        return $this->postJson('/rq/subscribe', ['query' => 'projects.attention', 'args' => $args]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function project(string $name, ClientRights $rights, array $attributes = []): Project
    {
        $project = $this->projectFor($rights);
        $project->update(['name' => $name, 'imprint_url' => 'https://example.com/imprint', ...$attributes]);

        return $project;
    }

    private function scan(Project $project, ScanStatus $status = ScanStatus::Done, int $violations = 0): void
    {
        Scan::query()->create([
            'project_id' => $project->id,
            'driver' => ScanDriver::Worker,
            'trigger' => Scan::MANUAL,
            'status' => $status,
            'finished_at' => now(),
            'violations' => $violations,
        ]);
    }
}
