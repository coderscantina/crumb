<?php

declare(strict_types=1);

namespace Tests\Feature\Project;

use App\Enums\ClientRights;
use App\Enums\PublicationStatus;
use App\Models\ManagedScript;
use App\Models\Project;
use App\Models\Publication;
use App\Models\Service;
use App\Policies\ProjectPolicy;
use App\Support\Records;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

/**
 * Decision 0003: what a client's people may do with their own client's
 * projects under each of the three rights.
 */
#[CoversClass(ProjectPolicy::class)]
#[CoversClass(Records::class)]
final class ClientRightsTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakePublishing();
    }

    /**
     * @return array<string, array{ClientRights}>
     */
    public static function rights(): array
    {
        return [
            'read-only' => [ClientRights::ReadOnly],
            'approve' => [ClientRights::Approve],
            'edit' => [ClientRights::Edit],
        ];
    }

    #[Test]
    #[DataProvider('rights')]
    public function every_right_reads_its_own_projects(ClientRights $rights): void
    {
        $project = $this->projectFor($rights);
        $this->actingAs($this->clientPerson($project->client));

        foreach (['projects.show', 'projects.services', 'projects.publications', 'projects.preview', 'managedScripts.list'] as $query) {
            $this->postJson('/rq/subscribe', ['query' => $query, 'args' => ['projectId' => $project->id]])->assertOk();
        }

        $this->postJson('/rq/subscribe', ['query' => 'projects.list', 'args' => ['clientId' => $project->client_id]])
            ->assertOk()
            ->assertJsonPath('result.0.id', $project->id);
    }

    #[Test]
    #[DataProvider('rights')]
    public function only_the_edit_right_changes_a_project(ClientRights $rights): void
    {
        $edits = $rights === ClientRights::Edit;
        $project = $this->projectFor($rights);
        $service = Service::factory()->create(['project_id' => $project->id]);
        $this->actingAs($this->clientPerson($project->client));
        $expected = $edits ? 200 : 403;

        $this->mutate('projects.updateTexts', ['id' => $project->id, 'version' => 1, 'locale' => 'en', 'texts' => ['banner.title' => 'Ours']])->assertStatus($expected);
        $this->mutate('projects.updateTheme', ['id' => $project->id, 'version' => $project->fresh()?->version, 'layout' => 'bar', 'position' => 'top'])->assertStatus($expected);
        $this->mutate('projects.updatePolicy', ['id' => $project->id, 'version' => $project->fresh()?->version, 'policyDefault' => 'opt-in', 'policyRegions' => [], 'reaskAfterRejectDays' => 90])->assertStatus($expected);
        $this->mutate('services.update', [...$this->serviceArgs($project), 'id' => $service->id, 'version' => 1])->assertStatus($expected);
        $this->mutate('services.create', [...$this->serviceArgs($project), 'projectId' => $project->id, 'key' => 'new-one', 'catalogKey' => null])->assertStatus($expected);
        $this->mutate('categories.create', ['projectId' => $project->id, 'key' => 'social', 'name' => 'Social', 'description' => 'Share buttons.'])->assertStatus($expected);
        $script = ManagedScript::factory()->create(['service_id' => $service->id]);
        $this->mutate('managedScripts.create', ['projectId' => $project->id, 'template' => 'hotjar', 'parameters' => ['siteId' => '1234567']])->assertStatus($expected);
        $this->mutate('managedScripts.update', ['id' => $script->id, 'version' => 1, 'parameters' => ['measurementId' => 'G-OURS123456']])->assertStatus($expected);
        $this->mutate('managedScripts.delete', ['id' => $script->id])->assertStatus($expected);
        $this->mutate('projects.publish', ['id' => $project->id])->assertStatus($expected);

        $this->assertSame($edits ? 'Ours' : null, $project->fresh()?->texts['en']['banner.title'] ?? null);
        $this->assertSame($edits ? ['hotjar'] : ['google-analytics'], ManagedScript::query()->pluck('template')->all());
        $this->assertSame($edits ? PublicationStatus::Published : null, Publication::query()->first()?->status);
    }

    #[Test]
    #[DataProvider('rights')]
    public function only_the_approve_right_approves_and_only_then_does_a_publish_wait(ClientRights $rights): void
    {
        $project = $this->projectFor($rights);
        $this->createAndActAs(role: 'admin');

        $published = $this->mutate('projects.publish', ['id' => $project->id])->assertOk()->json('result');
        $this->assertSame($rights === ClientRights::Approve ? 'pending' : 'published', $published['status']);

        $this->actingAs($this->clientPerson($project->client));
        $this->mutate('projects.approve', ['id' => $published['id']])
            ->assertStatus($rights === ClientRights::Approve ? 200 : 403);
    }

    #[Test]
    #[DataProvider('rights')]
    public function no_right_creates_or_deletes_projects_or_sees_the_clients(ClientRights $rights): void
    {
        $project = $this->projectFor($rights);
        $this->actingAs($this->clientPerson($project->client));

        $this->mutate('projects.create', ['clientId' => $project->client_id, 'name' => 'Another', 'domains' => [], 'defaultLocale' => 'en'])->assertForbidden();
        $this->mutate('projects.delete', ['id' => $project->id])->assertForbidden();
        $this->postJson('/rq/subscribe', ['query' => 'clients.list'])->assertForbidden();
        // Every client's projects, or another client's: not theirs to ask.
        $this->postJson('/rq/subscribe', ['query' => 'projects.list', 'args' => ['clientId' => null]])->assertForbidden();

        $this->assertNotNull(Project::query()->find($project->id));
    }

    #[Test]
    public function a_client_person_never_reaches_another_clients_project_in_the_same_team(): void
    {
        $theirs = $this->projectFor(ClientRights::Edit);
        $mine = $this->projectFor(ClientRights::Edit);
        $service = Service::factory()->create(['project_id' => $theirs->id]);
        $script = ManagedScript::factory()->create(['service_id' => $service->id]);
        $this->createAndActAs(role: 'admin');
        $pending = $this->projectFor(ClientRights::Approve);
        $publication = $this->mutate('projects.publish', ['id' => $pending->id])->json('result.id');
        $this->actingAs($this->clientPerson($mine->client));

        foreach (['projects.show', 'projects.services', 'projects.publications', 'projects.preview', 'managedScripts.list'] as $query) {
            $this->postJson('/rq/subscribe', ['query' => $query, 'args' => ['projectId' => $theirs->id]])->assertForbidden();
        }
        $this->postJson('/rq/subscribe', ['query' => 'projects.list', 'args' => ['clientId' => $theirs->client_id]])->assertForbidden();

        $this->mutate('projects.update', ['id' => $theirs->id, 'version' => 1, 'name' => 'x', 'domains' => [], 'defaultLocale' => 'en', 'locales' => ['en']])->assertForbidden();
        $this->mutate('projects.updateTexts', ['id' => $theirs->id, 'version' => 1, 'locale' => 'en', 'texts' => []])->assertForbidden();
        $this->mutate('projects.publish', ['id' => $theirs->id])->assertForbidden();
        $this->mutate('services.delete', ['id' => $service->id])->assertForbidden();
        $this->mutate('managedScripts.create', ['projectId' => $theirs->id, 'template' => 'hotjar', 'parameters' => ['siteId' => '1234567']])->assertForbidden();
        $this->mutate('managedScripts.update', ['id' => $script->id, 'version' => 1, 'parameters' => ['measurementId' => 'G-MINE123456']])->assertForbidden();
        $this->mutate('managedScripts.delete', ['id' => $script->id])->assertForbidden();
        $this->mutate('categories.delete', ['id' => $theirs->categories()->where('key', 'marketing')->value('id')])->assertForbidden();
        $this->mutate('projects.approve', ['id' => $publication])->assertForbidden();
        $this->postJson("/api/projects/{$theirs->id}/install-check")->assertForbidden();

        $this->assertNotNull(Service::query()->find($service->id));
        $this->assertSame([['measurementId' => 'G-TEST123456']], ManagedScript::query()->pluck('parameters')->all());
        $this->assertSame(1, $theirs->fresh()?->version);
    }

    #[Test]
    public function a_client_person_reads_no_history_of_another_clients_deleted_project(): void
    {
        $theirs = $this->projectFor(ClientRights::Edit);
        $mine = $this->projectFor(ClientRights::Edit);
        $this->createAndActAs(role: 'admin');
        $this->mutate('projects.delete', ['id' => $theirs->id])->assertOk();
        $history = ['query' => 'audit.history', 'args' => ['type' => 'projects', 'id' => $theirs->id]];

        $this->assertNotSame([], $this->postJson('/rq/query', $history)->assertOk()->json('result'));

        $this->actingAs($this->clientPerson($mine->client));
        $this->postJson('/rq/query', $history)->assertForbidden();
    }

    /**
     * @return array<string, mixed>
     */
    private function serviceArgs(Project $project): array
    {
        return [
            'categoryId' => $project->categories()->where('key', 'analytics')->value('id'),
            'name' => 'Stats',
            'vendor' => 'Stats Ltd.',
            'description' => 'Counts visits.',
            'privacyPolicyUrl' => 'https://stats.example/privacy',
            'hosts' => ['stats.example'],
            'cookies' => [['name' => '_s', 'retentionDays' => 30]],
            'storage' => [],
            'consentMode' => ['analytics_storage'],
        ];
    }
}
