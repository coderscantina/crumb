<?php

declare(strict_types=1);

namespace Tests\Feature\Project;

use App\Enums\ClientRights;
use App\Models\ManagedScript;
use App\Models\Project;
use App\Models\Service;
use App\Mutations\Project\CreateEnvironmentProject;
use App\Mutations\Project\DeleteProject;
use App\Policies\ProjectPolicy;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(CreateEnvironmentProject::class)]
#[CoversClass(DeleteProject::class)]
#[CoversClass(ProjectPolicy::class)]
final class CreateEnvironmentProjectTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    private Filesystem $disk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->disk = $this->fakePublishing();
        $this->createAndActAs(role: 'admin');
    }

    #[Test]
    public function a_copy_of_production_takes_every_group_and_the_links_but_no_domains_or_cookie_domain(): void
    {
        $production = $this->production();

        $id = $this->mutate('projects.createEnvironment', ['projectId' => $production->id, 'name' => 'relaunch', 'copy' => true])
            ->assertOk()
            ->assertJsonPath('result.environment', 'relaunch')
            ->assertJsonPath('result.parentId', $production->id)
            ->assertJsonPath('result.domains', [])
            ->assertJsonPath('result.privacyPolicyUrl', 'https://www.example.com/privacy')
            ->assertJsonPath('result.imprintUrl', 'https://www.example.com/imprint')
            ->assertJsonPath('result.cookieDomain', null)
            ->assertJsonPath('result.layout', 'bar')
            ->assertJsonPath('result.policyDefault', 'opt-out')
            ->assertJsonPath('result.texts', ['en' => ['banner.title' => 'Ours']])
            ->assertJsonPath('result.environments.0.id', $production->id)
            ->assertJsonPath('result.environments.1.name', 'relaunch')
            ->json('result.id');

        $environment = Project::query()->findOrFail($id);
        $this->assertNotSame($production->key, $environment->key);
        $this->assertSame(['ga'], $environment->services()->pluck('key')->all());
        $this->assertSame(1, ManagedScript::query()->where('project_id', $id)->count());

        $empty = $this->mutate('projects.createEnvironment', ['projectId' => $production->id, 'name' => 'blank', 'copy' => false])
            ->assertOk()
            ->assertJsonPath('result.layout', 'box')
            ->json('result.id');
        $this->assertSame(0, Service::query()->where('project_id', $empty)->count());

        $this->mutate('projects.createEnvironment', ['projectId' => $production->id, 'name' => 'relaunch', 'copy' => false])->assertUnprocessable();
        $this->mutate('projects.createEnvironment', ['projectId' => $id, 'name' => 'nested', 'copy' => false])->assertUnprocessable();
    }

    #[Test]
    public function a_test_environment_publishes_its_own_file_without_approval_and_production_stays(): void
    {
        $production = $this->projectFor(ClientRights::Approve);
        $production->update(['cookie_domain' => 'example.com']);
        $this->mutate('projects.publish', ['id' => $production->id])->assertOk()->assertJsonPath('result.status', 'pending');
        $environment = $this->environment($production);
        $environment->update(['privacy_policy_url' => 'https://staging.example.com/privacy']);

        $this->mutate('projects.publish', ['id' => $environment->id])
            ->assertOk()
            ->assertJsonPath('result.status', 'published')
            ->assertJsonPath('result.configVersion', 1);

        $config = json_decode($this->configIn((string) $this->disk->get("p_{$environment->key}.js")), true);
        $this->assertSame($environment->key, $config['project']);
        $this->assertArrayNotHasKey('cookieDomain', $config, 'a test environment never shares consent');
        $this->assertSame("crumb-{$environment->key}", $config['state']);
        $this->assertFalse($this->disk->exists("p_{$production->key}.js"), 'production waits for its client');
    }

    #[Test]
    public function lists_counts_and_the_dashboard_show_production_only(): void
    {
        $production = $this->projectFor(ClientRights::Edit);
        $environment = $this->environment($production);

        $this->postJson('/rq/subscribe', ['query' => 'projects.list', 'args' => ['clientId' => null]])
            ->assertOk()
            ->assertJsonCount(1, 'result')
            ->assertJsonPath('result.0.id', $production->id)
            ->assertJsonPath('result.0.environmentIds', [$environment->id]);
        $this->postJson('/rq/subscribe', ['query' => 'clients.list'])->assertOk()->assertJsonPath('result.0.projects', 1);
        $this->postJson('/rq/subscribe', ['query' => 'projects.attention'])->assertOk()->assertJsonMissing(['projectId' => $environment->id]);
        $this->postJson('/rq/subscribe', ['query' => 'projects.show', 'args' => ['projectId' => $environment->id]])->assertOk();
    }

    #[Test]
    public function deleting_production_deletes_its_test_environments(): void
    {
        $production = $this->production();
        $environment = $this->environment($production);
        $kept = $this->environment($production, 'kept');

        $this->mutate('projects.delete', ['id' => $environment->id])->assertOk();
        $this->assertNull(Project::query()->find($environment->id));
        $this->assertNotNull(Project::query()->find($production->id));

        $this->mutate('projects.delete', ['id' => $production->id])->assertOk();
        $this->assertNull(Project::query()->find($kept->id));
    }

    #[Test]
    public function the_right_to_edit_creates_publishes_and_deletes_a_test_environment(): void
    {
        $editable = $this->projectFor(ClientRights::Edit);
        $readOnly = $this->projectFor(ClientRights::ReadOnly);
        $theirs = $this->environment($readOnly);
        $this->actingAs($this->clientPerson($editable->client));

        $id = $this->mutate('projects.createEnvironment', ['projectId' => $editable->id, 'name' => 'relaunch', 'copy' => true])->assertOk()->json('result.id');
        Project::query()->findOrFail($id)->update(['privacy_policy_url' => 'https://staging.example.com/privacy']);
        $this->mutate('projects.publish', ['id' => $id])->assertOk();
        $this->mutate('projects.delete', ['id' => $id])->assertOk();
        $this->mutate('projects.delete', ['id' => $editable->id])->assertForbidden();

        $this->actingAs($this->clientPerson($readOnly->client));
        $this->mutate('projects.createEnvironment', ['projectId' => $readOnly->id, 'name' => 'mine', 'copy' => false])->assertForbidden();
        $this->mutate('projects.delete', ['id' => $theirs->id])->assertForbidden();
    }

    #[Test]
    public function a_client_person_reaches_no_environment_of_another_client(): void
    {
        $mine = $this->projectFor(ClientRights::Edit);
        $production = $this->projectFor(ClientRights::Edit);
        $theirs = $this->environment($production);
        $this->actingAs($this->clientPerson($mine->client));

        $this->mutate('projects.createEnvironment', ['projectId' => $production->id, 'name' => 'mine', 'copy' => true])->assertForbidden();
        $this->mutate('projects.promote', ['id' => $theirs->id])->assertForbidden();
        $this->mutate('projects.delete', ['id' => $theirs->id])->assertForbidden();
        $this->postJson('/rq/subscribe', ['query' => 'projects.promoteReview', 'args' => ['projectId' => $theirs->id]])->assertForbidden();

        $this->assertSame(1, Project::query()->whereNotNull('parent_id')->count());
    }

    private function production(): Project
    {
        $production = Project::factory()->create([
            'domains' => ['www.example.com'],
            'cookie_domain' => 'example.com',
            'privacy_policy_url' => 'https://www.example.com/privacy',
            'imprint_url' => 'https://www.example.com/imprint',
            'theme' => ['layout' => 'bar', 'position' => 'bottom', 'tokens' => [], 'css' => ''],
            'policy_default' => 'opt-out',
            'texts' => ['en' => ['banner.title' => 'Ours']],
        ]);
        ManagedScript::factory()->create(['service_id' => Service::factory()->create(['project_id' => $production->id, 'key' => 'ga'])->id]);

        return $production;
    }

    private function environment(Project $production, string $name = 'relaunch'): Project
    {
        $environment = Project::factory()->create(['team_id' => $production->team_id, 'client_id' => $production->client_id]);
        $environment->parent_id = $production->id;
        $environment->environment = $name;
        $environment->save();

        return $environment;
    }
}
