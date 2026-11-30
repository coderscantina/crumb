<?php

declare(strict_types=1);

namespace Tests\Feature\Project;

use App\Actions\Projects\PromoteEnvironment;
use App\Enums\ClientRights;
use App\Models\Category;
use App\Models\Project;
use App\Models\Service;
use App\Models\User;
use App\Mutations\Project\PromoteProject;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(PromoteProject::class)]
#[CoversClass(PromoteEnvironment::class)]
final class PromoteProjectTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    private Filesystem $disk;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->disk = $this->fakePublishing();
        $this->admin = $this->createAndActAs(role: 'admin');
    }

    #[Test]
    public function a_promote_with_an_added_service_waits_for_the_client_and_asks_visitors_again(): void
    {
        [$production, $environment] = $this->liveWithEnvironment();
        Service::factory()->create(['project_id' => $environment->id, 'key' => 'hotjar', 'category_id' => $environment->categories()->where('key', 'analytics')->value('id')]);

        $pending = $this->mutate('projects.promote', ['id' => $environment->id])
            ->assertOk()
            ->assertJsonPath('result.status', 'pending')
            ->json('result.id');

        $this->actingAs($this->clientPerson($production->client));
        $this->mutate('projects.approve', ['id' => $pending])->assertOk()->assertJsonPath('result.scopeVersion', 2);

        $config = json_decode($this->configIn((string) $this->disk->get("p_{$production->key}.js")), true);
        $this->assertSame($production->key, $config['project']);
        $this->assertSame('example.com', $config['cookieDomain']);
        $this->assertContains('hotjar', array_column($config['services'], 'key'));
        $this->assertNotNull($environment->fresh()?->promoted_at, 'the test environment stays, marked as promoted');
    }

    #[Test]
    public function a_promote_of_texts_and_theme_keeps_the_visitors_choice(): void
    {
        [$production, $environment] = $this->liveWithEnvironment();
        $environment->update([
            'texts' => ['en' => ['banner.title' => 'Relaunched']],
            'theme' => ['layout' => 'bar', 'position' => 'bottom', 'tokens' => [], 'css' => ''],
        ]);

        $pending = $this->mutate('projects.promote', ['id' => $environment->id])->assertOk()->json('result.id');
        $this->actingAs($this->clientPerson($production->client));
        $this->mutate('projects.approve', ['id' => $pending])->assertOk()->assertJsonPath('result.scopeVersion', 1);

        $production->refresh();
        $this->assertSame('bar', $production->theme['layout']);
        $this->assertSame(['www.example.com'], $production->domains, 'domains stay production\'s');
        $this->assertSame('https://www.example.com/privacy', $production->privacy_policy_url, 'links stay production\'s');
    }

    #[Test]
    public function promoting_needs_the_right_to_publish_production_and_a_test_environment(): void
    {
        [$production, $environment] = $this->liveWithEnvironment();

        $this->mutate('projects.promote', ['id' => $production->id])->assertForbidden();

        $this->actingAs($this->clientPerson($production->client));
        $this->mutate('projects.promote', ['id' => $environment->id])->assertForbidden();
        $this->assertNull($environment->fresh()?->promoted_at);
    }

    /**
     * Production of a client that approves, live at version 1 with a cookie
     * domain, and a test environment copied from it.
     *
     * @return array{Project, Project}
     */
    private function liveWithEnvironment(): array
    {
        $production = $this->projectFor(ClientRights::Approve);
        $production->update(['domains' => ['www.example.com'], 'cookie_domain' => 'example.com', 'privacy_policy_url' => 'https://www.example.com/privacy']);
        Service::factory()->create(['project_id' => $production->id, 'key' => 'ga4', 'category_id' => Category::query()->where('project_id', $production->id)->where('key', 'analytics')->value('id')]);
        $pending = $this->mutate('projects.publish', ['id' => $production->id])->json('result.id');
        $this->actingAs($this->clientPerson($production->client));
        $this->mutate('projects.approve', ['id' => $pending])->assertOk();
        $this->actingAs($this->admin);

        $id = $this->mutate('projects.createEnvironment', ['projectId' => $production->id, 'name' => 'relaunch', 'copy' => true])->assertOk()->json('result.id');

        return [$production, Project::query()->findOrFail($id)];
    }
}
