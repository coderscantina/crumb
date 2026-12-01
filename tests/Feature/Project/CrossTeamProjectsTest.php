<?php

declare(strict_types=1);

namespace Tests\Feature\Project;

use App\Enums\ClientRights;
use App\Models\Category;
use App\Models\Client;
use App\Models\ConsentRecord;
use App\Models\ManagedScript;
use App\Models\Project;
use App\Models\Publication;
use App\Models\Scan;
use App\Models\Service;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Kit\Reactive\Registry\Catalog;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

/**
 * Decision 0003: an admin of team A gets nothing of team B through any
 * client, project, category, service, managed script or publishing operation, and changes
 * nothing there. Every operation of those features is listed, and a new one
 * without a case here fails the test.
 */
final class CrossTeamProjectsTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    private const array FEATURES = ['clients.', 'projects.', 'categories.', 'services.', 'managedScripts.'];

    /** Operations with no team data to leak: static, shipped content. */
    private const array SHARED = [
        'services.catalog', 'projects.textSources', 'clients.create', 'projects.create', 'clients.list', 'projects.list',
        'projects.attention', 'managedScripts.templates', 'projects.activity', 'projects.consent',
    ];

    #[Test]
    public function an_admin_of_another_team_reaches_nothing_and_changes_nothing(): void
    {
        $this->fakePublishing();
        Http::fake();
        $teamB = Team::factory()->create();
        $project = $this->projectFor(ClientRights::Approve, $teamB);
        $service = Service::factory()->create(['project_id' => $project->id]);
        $category = Category::factory()->create(['project_id' => $project->id]);
        $script = ManagedScript::factory()->create(['service_id' => $service->id]);
        $publication = new Publication(['project_id' => $project->id, 'status' => 'pending', 'config' => (object) [], 'locales' => (object) [], 'scope' => []]);
        $publication->team_id = $teamB->id;
        $publication->save();
        $client = $project->client;
        $scan = new Scan(['project_id' => $project->id, 'driver' => 'cloudflare', 'trigger' => Scan::MANUAL, 'status' => 'done', 'finished_at' => now()]);
        $scan->team_id = $teamB->id;
        $scan->save();
        ConsentRecord::factory()->create(['project_id' => $project->id]);
        $this->artisan('consent:rollup --lag=0')->assertSuccessful();

        $this->createAndActAs(role: 'admin');

        $queries = [
            'projects.show' => ['projectId' => $project->id],
            'projects.services' => ['projectId' => $project->id],
            'projects.publications' => ['projectId' => $project->id],
            'projects.preview' => ['projectId' => $project->id],
            'managedScripts.list' => ['projectId' => $project->id],
            'projects.promoteReview' => ['projectId' => $project->id],
        ];
        $mutations = [
            'clients.update' => ['id' => $client->id, 'version' => 1, 'name' => 'Taken', 'rights' => 'edit'],
            'clients.delete' => ['id' => $client->id],
            'clients.invite' => ['clientId' => $client->id, 'email' => 'someone@example.com'],
            'projects.update' => ['id' => $project->id, 'version' => 1, 'name' => 'Taken', 'domains' => [], 'defaultLocale' => 'en', 'locales' => ['en']],
            'projects.updatePolicy' => ['id' => $project->id, 'version' => 1, 'policyDefault' => 'opt-in', 'policyRegions' => [], 'reaskAfterRejectDays' => 30],
            'projects.updateTheme' => ['id' => $project->id, 'version' => 1, 'layout' => 'bar', 'position' => 'top'],
            'projects.updateTexts' => ['id' => $project->id, 'version' => 1, 'locale' => 'en', 'texts' => []],
            'projects.delete' => ['id' => $project->id],
            'projects.copySettings' => ['id' => $project->id, 'sourceId' => (string) Str::ulid(), 'groups' => ['theme']],
            'projects.setTemplate' => ['id' => $project->id, 'template' => true],
            'projects.publish' => ['id' => $project->id],
            'projects.createEnvironment' => ['projectId' => $project->id, 'name' => 'relaunch', 'copy' => true],
            'projects.promote' => ['id' => $project->id],
            'projects.approve' => ['id' => $publication->id],
            'projects.reject' => ['id' => $publication->id],
            'categories.create' => ['projectId' => $project->id, 'key' => 'taken', 'name' => 'Taken', 'description' => 'Taken.'],
            'categories.update' => ['id' => $category->id, 'preselected' => true, 'name' => 'Taken'],
            'categories.delete' => ['id' => $category->id],
            'services.create' => ['projectId' => $project->id, 'categoryId' => $category->id, 'key' => 'taken', 'catalogKey' => null, 'name' => 'x', 'vendor' => 'x', 'description' => 'x', 'privacyPolicyUrl' => 'https://x.example', 'hosts' => [], 'cookies' => [], 'storage' => [], 'consentMode' => []],
            'services.update' => ['id' => $service->id, 'version' => 1, 'categoryId' => $category->id, 'name' => 'x', 'vendor' => 'x', 'description' => 'x', 'privacyPolicyUrl' => 'https://x.example', 'hosts' => [], 'cookies' => [], 'storage' => [], 'consentMode' => []],
            'services.delete' => ['id' => $service->id],
            'services.applyUpdate' => ['id' => $service->id],
            'managedScripts.create' => ['projectId' => $project->id, 'template' => 'google-analytics', 'parameters' => ['measurementId' => 'G-TAKEN12345']],
            'managedScripts.update' => ['id' => $script->id, 'version' => 1, 'parameters' => ['measurementId' => 'G-TAKEN12345']],
            'managedScripts.delete' => ['id' => $script->id],
        ];

        $catalog = app(Catalog::class);
        $ours = array_values(array_filter(
            [...array_keys($catalog->queries()), ...array_keys($catalog->mutations())],
            fn (string $name): bool => array_any(self::FEATURES, fn (string $prefix): bool => str_starts_with($name, $prefix)),
        ));
        $this->assertEqualsCanonicalizing($ours, [...array_keys($queries), ...array_keys($mutations), ...self::SHARED], 'every operation has a cross-team case');

        foreach ($queries as $name => $args) {
            $this->postJson('/rq/subscribe', ['query' => $name, 'args' => $args])->assertNotFound();
        }
        foreach ($mutations as $name => $args) {
            $this->mutate($name, $args)->assertNotFound();
        }
        $this->postJson("/api/projects/{$project->id}/install-check")->assertNotFound();

        // The listing and creating operations act in team A only.
        $this->postJson('/rq/subscribe', ['query' => 'clients.list'])->assertOk()->assertJsonCount(0, 'result');
        $this->postJson('/rq/subscribe', ['query' => 'projects.list', 'args' => ['clientId' => null]])->assertOk()->assertJsonCount(0, 'result');
        $this->postJson('/rq/subscribe', ['query' => 'projects.list', 'args' => ['clientId' => $client->id]])->assertOk()->assertJsonCount(0, 'result');
        // The dashboard's lists: team B's draft, scan and records stay out of them.
        foreach (['projects.attention', 'projects.activity', 'projects.consent'] as $name) {
            $this->postJson('/rq/subscribe', ['query' => $name])->assertOk()->assertJsonCount(0, 'result');
        }
        $this->postJson('/rq/subscribe', ['query' => 'projects.attention', 'args' => ['clientId' => $client->id]])->assertOk()->assertJsonCount(0, 'result');
        $this->postJson('/rq/subscribe', ['query' => 'projects.activity', 'args' => ['clientId' => $client->id]])->assertOk()->assertJsonCount(0, 'result');
        $this->postJson('/rq/subscribe', ['query' => 'projects.consent', 'args' => ['clientId' => $client->id]])->assertNotFound();
        $this->mutate('projects.create', ['clientId' => $client->id, 'name' => 'Into B', 'domains' => [], 'defaultLocale' => 'en'])->assertNotFound();
        $ours = $this->mutate('clients.create', ['name' => 'Ours'])->assertOk()->json('result.id');
        // Their project cannot be the start of one of ours.
        $this->mutate('projects.create', ['clientId' => $ours, 'name' => 'Copy', 'domains' => [], 'defaultLocale' => 'en', 'copyFrom' => $project->id, 'copy' => ['theme']])->assertNotFound();

        $this->assertSame([], $this->fakePublishing()->allFiles());
        Http::assertNothingSent();
        $theirs = Project::query()->withoutTeamScope()->findOrFail($project->id);
        $this->assertSame([1, 1, []], [Project::query()->withoutTeamScope()->count(), $theirs->version, $theirs->texts]);
        $this->assertNotSame('Taken', $theirs->name);
        $this->assertNotSame('Taken', Client::query()->withoutTeamScope()->find($client->id)?->name);
        $this->assertNotNull(Service::query()->withoutTeamScope()->find($service->id));
        $this->assertSame([['measurementId' => 'G-TEST123456']], ManagedScript::query()->withoutTeamScope()->pluck('parameters')->all());
        $this->assertNotNull(Category::query()->withoutTeamScope()->find($category->id));
        $this->assertSame('pending', Publication::query()->withoutTeamScope()->find($publication->id)?->status->value);
        $this->assertSame(1, Client::query()->withoutTeamScope()->where('team_id', $teamB->id)->count());
        $this->assertNull($teamB->fresh()?->template_project_id);
    }
}
