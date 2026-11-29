<?php

declare(strict_types=1);

namespace Tests\Feature\Publishing;

use App\Actions\Publishing\CompileProject;
use App\Actions\Publishing\Publish;
use App\Actions\Publishing\WritePublication;
use App\Enums\ClientRights;
use App\Enums\PublicationStatus;
use App\Models\Category;
use App\Models\Project;
use App\Models\Publication;
use App\Models\Service;
use App\Mutations\Project\ApprovePublication;
use App\Mutations\Project\PublishProject;
use App\Mutations\Project\RejectPublication;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(CompileProject::class)]
#[CoversClass(WritePublication::class)]
#[CoversClass(Publish::class)]
#[CoversClass(PublishProject::class)]
#[CoversClass(ApprovePublication::class)]
#[CoversClass(RejectPublication::class)]
final class PublishTest extends TestCase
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
    public function a_publish_writes_the_project_file_the_pointer_the_ui_chunk_and_a_locale_file_per_locale(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        Service::factory()->create(['project_id' => $project->id, 'key' => 'ga4', 'hosts' => ['tags.localhost']]);

        $this->mutate('projects.publish', ['id' => $project->id])
            ->assertOk()
            ->assertJsonPath('result.status', 'published')
            ->assertJsonPath('result.configVersion', 1)
            ->assertJsonPath('result.scopeVersion', 1);

        $key = $project->key;
        $versioned = (string) $this->disk->get("p_{$key}.v1.js");
        $this->assertSame($versioned, $this->disk->get("p_{$key}.js"));
        $this->assertStringEndsWith(file_get_contents(base_path('tests/Fixtures/runtime/loader.js')), $versioned);
        $this->assertTrue($this->disk->exists('crumb-ui.0123456789.js'));

        $config = json_decode($this->configIn($versioned), true);
        $this->assertSame($key, $config['project']);
        $this->assertSame(self::PUBLISH_URL."/l/{$key}.v1/", $config['locales']['base']);
        $this->assertSame(['necessary', 'functional', 'analytics', 'marketing'], array_column($config['categories'], 'key'));
        $this->assertSame([['key' => 'ga4', 'category' => 'analytics']], array_map(fn (array $s): array => ['key' => $s['key'], 'category' => $s['category']], $config['services']));

        foreach (['de', 'en'] as $locale) {
            $texts = json_decode((string) $this->disk->get("l/{$key}.v1/{$locale}.json"), true);
            $this->assertSame($locale, $texts['locale']);
            $this->assertFalse($texts['reviewed'], 'the shipped drafts are unreviewed');
            $this->assertSame(['ga4'], array_keys($texts['services']));
        }
    }

    #[Test]
    public function every_published_config_and_locale_file_validates_against_the_schema(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $project->update([
            'imprint_url' => 'https://example.com/imprint',
            'policy_regions' => ['EEA' => 'opt-in', 'US-CA' => 'opt-out'],
            'theme' => ['layout' => 'bar', 'position' => 'bottom', 'tokens' => ['primary' => '#0f6b5c', 'radius' => '4px'], 'css' => '.title { letter-spacing: 0; }', 'floatingButton' => 'bottom-left'],
            'texts' => ['de' => ['banner.title' => 'Datenschutz']],
            'domains' => ['shop.example.com', 'example.de'],
            'cookie_domain' => 'example.com',
            'link_handoff' => true,
        ]);
        Service::factory()->create(['project_id' => $project->id, 'key' => 'ga4', 'consent_mode' => ['analytics_storage'], 'storage' => [['type' => 'local', 'key' => '_ga*']]]);
        Service::factory()->in('necessary')->create(['project_id' => $project->id, 'key' => 'session', 'hosts' => [], 'cookies' => [['name' => 'sid', 'retentionDays' => null]]]);
        Category::factory()->create(['project_id' => $project->id, 'key' => 'social']);

        $this->mutate('projects.publish', ['id' => $project->id])->assertOk();
        // An empty project too: no services, nothing but defaults.
        $empty = $this->projectFor(ClientRights::Edit);
        $this->mutate('projects.publish', ['id' => $empty->id])->assertOk();

        $configs = 0;
        $locales = 0;
        foreach ($this->disk->allFiles() as $file) {
            if (preg_match('/^p_[a-z0-9]+(\.v\d+)?\.js$/', $file) === 1) {
                $this->assertSame([], $this->schemaErrors('Config', $this->configIn((string) $this->disk->get($file))), $file);
                $configs++;
            } elseif (str_ends_with($file, '.json')) {
                $this->assertSame([], $this->schemaErrors('LocaleFile', (string) $this->disk->get($file)), $file);
                $locales++;
            }
        }

        $this->assertSame(4, $configs, 'two versioned files and two pointers');
        $this->assertNotSame([], $this->schemaErrors('Config', '{"schema":1}'), 'the validator rejects what the schema rejects');
        $this->assertSame(4, $locales, 'de and en for both projects');
    }

    #[Test]
    public function the_config_carries_the_consent_lifetime_the_floating_button_and_shared_consent_only_when_set(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $project->update([
            'domains' => ['shop.example.com', 'example.de'],
            'consent_lifetime_days' => 200,
            'cookie_domain' => 'example.com',
            'link_handoff' => true,
            'theme' => [...$project->theme, 'floatingButton' => 'bottom-right'],
        ]);

        $config = app(CompileProject::class)->execute($project->fresh() ?? $project)->config;
        $this->assertSame(200, $config->policy->consentLifetimeDays);
        $this->assertSame('bottom-right', $config->theme->floatingButton);
        $this->assertEquals((object) ['cookieDomain' => 'example.com', 'handoff' => ['shop.example.com', 'example.de']], $config->sharing);

        // One domain has nowhere to hand to; a theme without the key has no button.
        $project->update(['domains' => ['shop.example.com'], 'cookie_domain' => null, 'theme' => ['layout' => 'box', 'position' => 'bottom-right', 'tokens' => [], 'css' => '']]);
        $config = app(CompileProject::class)->execute($project->fresh() ?? $project)->config;
        $this->assertObjectNotHasProperty('sharing', $config);
        $this->assertObjectNotHasProperty('floatingButton', $config->theme);
    }

    #[Test]
    public function a_text_only_change_raises_the_version_but_not_the_scope_version(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        Service::factory()->create(['project_id' => $project->id]);
        $this->mutate('projects.publish', ['id' => $project->id])->assertJsonPath('result.scopeVersion', 1);

        $this->mutate('projects.updateTexts', ['id' => $project->id, 'version' => $project->fresh()?->version, 'locale' => 'en', 'texts' => ['banner.title' => 'Cookies, briefly']])->assertOk();
        $this->mutate('projects.updateTheme', ['id' => $project->id, 'version' => $project->fresh()?->version, 'layout' => 'modal', 'position' => 'center', 'tokens' => [], 'css' => ''])->assertOk();

        $this->mutate('projects.publish', ['id' => $project->id])
            ->assertJsonPath('result.configVersion', 2)
            ->assertJsonPath('result.scopeVersion', 1);

        $config = json_decode($this->configIn((string) $this->disk->get("p_{$project->key}.js")), true);
        $this->assertSame([2, 1], [$config['version'], $config['scopeVersion']]);
        $this->assertSame('Cookies, briefly', json_decode((string) $this->disk->get("l/{$project->key}.v2/en.json"), true)['banner']['title']);
    }

    #[Test]
    public function adding_a_service_raises_the_scope_version(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $this->mutate('projects.publish', ['id' => $project->id])->assertJsonPath('result.scopeVersion', 1);

        Service::factory()->create(['project_id' => $project->id, 'key' => 'ga4']);

        $this->mutate('projects.publish', ['id' => $project->id])
            ->assertJsonPath('result.configVersion', 2)
            ->assertJsonPath('result.scopeVersion', 2);
    }

    #[Test]
    public function moving_a_service_or_adding_a_category_raises_the_scope_version_and_removing_one_does_not(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $service = Service::factory()->create(['project_id' => $project->id]);
        $this->mutate('projects.publish', ['id' => $project->id]);

        $service->update(['category_id' => $project->categories()->where('key', 'marketing')->value('id')]);
        $this->mutate('projects.publish', ['id' => $project->id])->assertJsonPath('result.scopeVersion', 2);

        Category::factory()->create(['project_id' => $project->id, 'key' => 'social']);
        $this->mutate('projects.publish', ['id' => $project->id])->assertJsonPath('result.scopeVersion', 3);

        $service->delete();
        $this->mutate('projects.publish', ['id' => $project->id])
            ->assertJsonPath('result.configVersion', 4)
            ->assertJsonPath('result.scopeVersion', 3);
    }

    #[Test]
    public function a_version_whose_file_exists_is_never_written_again(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        // Left behind by a publish whose transaction did not commit.
        $this->disk->put("p_{$project->key}.v1.js", 'cached somewhere forever');

        $this->mutate('projects.publish', ['id' => $project->id])->assertJsonPath('result.configVersion', 2);

        $this->assertSame('cached somewhere forever', $this->disk->get("p_{$project->key}.v1.js"));
    }

    #[Test]
    public function a_missing_privacy_policy_blocks_the_publish(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $project->update(['privacy_policy_url' => null]);

        $this->mutate('projects.publish', ['id' => $project->id])->assertUnprocessable()->assertJsonValidationErrors('project');

        $this->assertSame([], $this->disk->allFiles());
    }

    #[Test]
    public function for_a_client_that_approves_a_publish_waits_and_approval_writes_what_was_requested(): void
    {
        $project = $this->projectFor(ClientRights::Approve);
        $this->mutate('projects.publish', ['id' => $project->id])->assertJsonPath('result.status', 'pending');
        $this->assertSame([], $this->disk->allFiles());

        // A change after the request is not part of what the client approves.
        Service::factory()->create(['project_id' => $project->id, 'key' => 'later']);
        $pending = Publication::query()->sole();

        $this->actingAs($this->clientPerson($project->client));
        $this->mutate('projects.approve', ['id' => $pending->id])
            ->assertOk()
            ->assertJsonPath('result.status', 'published')
            ->assertJsonPath('result.configVersion', 1);

        $config = json_decode($this->configIn((string) $this->disk->get("p_{$project->key}.js")), true);
        $this->assertSame([], $config['services']);
        $this->assertNotNull($pending->fresh()?->decided_by);
    }

    #[Test]
    public function a_rejected_publish_writes_nothing_and_a_new_request_supersedes_a_waiting_one(): void
    {
        $project = $this->projectFor(ClientRights::Approve);
        $this->mutate('projects.publish', ['id' => $project->id]);
        $this->mutate('projects.publish', ['id' => $project->id]);

        [$first, $second] = Publication::query()->orderBy('id')->get()->all();
        $this->assertSame(PublicationStatus::Superseded, $first->status);

        $this->actingAs($this->clientPerson($project->client));
        $this->mutate('projects.approve', ['id' => $first->id])->assertUnprocessable();
        $this->mutate('projects.reject', ['id' => $second->id])->assertJsonPath('result.status', 'rejected');

        $this->assertSame([], $this->disk->allFiles());
        $this->assertNull(Project::query()->with('livePublication')->find($project->id)?->livePublication);
    }
}
