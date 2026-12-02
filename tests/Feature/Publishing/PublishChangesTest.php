<?php

declare(strict_types=1);

namespace Tests\Feature\Publishing;

use App\Actions\Projects\UpdateCatalogService;
use App\Actions\Publishing\DescribeChanges;
use App\Enums\ClientRights;
use App\Models\Category;
use App\Models\Experiment;
use App\Models\Project;
use App\Models\Service;
use App\Models\User;
use App\Queries\Project\PreviewProject;
use App\Support\CurrentTeam;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\FakesServiceCatalog;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(DescribeChanges::class)]
#[CoversClass(PreviewProject::class)]
final class PublishChangesTest extends TestCase
{
    use FakesServiceCatalog;
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakePublishing();
        $this->admin = $this->createAndActAs(role: 'admin');
    }

    #[Test]
    public function a_project_has_nothing_to_publish_right_after_a_publish(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        Service::factory()->create(['project_id' => $project->id, 'key' => 'ga4']);

        $draft = $this->preview($project);
        $this->assertSame([], $draft['changes'], 'a first publish has no version to compare with');
        $this->assertFalse($draft['unchanged']);

        $this->mutate('projects.publish', ['id' => $project->id])->assertOk();

        $live = $this->preview($project);
        $this->assertSame([], $live['changes']);
        $this->assertTrue($live['unchanged']);
        $this->assertNull($live['pendingChanges']);
    }

    #[Test]
    public function the_preview_lists_what_the_next_publish_changes_for_visitors(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $moved = Service::factory()->create(['project_id' => $project->id, 'key' => 'ga4', 'name' => 'Analytics tool']);
        $changed = Service::factory()->create(['project_id' => $project->id, 'key' => 'maps', 'name' => 'Maps']);
        $removed = Service::factory()->create(['project_id' => $project->id, 'key' => 'chat', 'name' => 'Chat']);
        $this->mutate('projects.publish', ['id' => $project->id])->assertOk();

        $moved->update(['category_id' => $project->categories()->where('key', 'marketing')->value('id')]);
        $changed->update(['cookies' => [['name' => '_maps', 'retentionDays' => 30]]]);
        $removed->delete();
        Category::factory()->create(['project_id' => $project->id, 'key' => 'social', 'name' => 'Social media']);
        $project->categories()->where('key', 'analytics')->firstOrFail()->update(['preselected' => true]);
        $this->mutate('managedScripts.create', ['projectId' => $project->id, 'template' => 'fathom', 'parameters' => ['siteId' => 'ABCDEFG']])->assertOk();
        $project->refresh()->update([
            'locales' => ['de', 'en', 'fr'],
            'imprint_url' => 'https://example.com/imprint',
            'policy_default' => 'opt-out',
            'policy_regions' => ['EEA' => 'opt-in', 'UK' => 'opt-in', 'CH' => 'opt-in'],
            'reask_after_reject_days' => 90,
            'cookie_domain' => 'example.com',
            'theme' => ['layout' => 'bar', 'position' => 'bottom', 'tokens' => ['buttons' => 'outline'], 'css' => '', 'settingsButton' => 'bottom-right', 'languageSwitcher' => true, 'serviceSwitches' => false],
            'texts' => ['en' => ['banner.title' => 'Cookies, briefly', 'services.maps.description' => 'Shows where we are.']],
        ]);

        $preview = $this->preview($project);
        $changes = [];
        foreach ($preview['changes'] as $change) {
            $changes[$change['type'].':'.($change['key'] ?? '')] = $change;
        }

        $this->assertFalse($preview['unchanged']);
        $this->assertTrue($preview['asksAgain']);
        $this->assertEqualsCanonicalizing([
            'service-moved:ga4', 'service-changed:maps', 'service-removed:chat', 'service-added:fathom', 'script-added:fathom',
            'category-added:social', 'category-preselected:analytics', 'texts:en', 'locale-added:fr', 'links:',
            'layout:', 'look:', 'settings-button:', 'language-switcher:', 'service-switches:', 'shared-consent:', 'policy-default:', 'policy-regions:', 'policy-reask:',
        ], array_keys($changes));

        $this->assertSame(['analytics', 'marketing', true], [$changes['service-moved:ga4']['from'], $changes['service-moved:ga4']['to'], $changes['service-moved:ga4']['asksAgain']]);
        $this->assertSame('Analytics tool', $changes['service-moved:ga4']['name']);
        $this->assertSame('Chat', $changes['service-removed:chat']['name'], 'a removed service keeps the name visitors knew');
        $this->assertFalse($changes['service-removed:chat']['asksAgain']);
        $this->assertTrue($changes['service-added:fathom']['asksAgain']);
        $this->assertTrue($changes['category-added:social']['asksAgain']);
        $this->assertSame('on', $changes['category-preselected:analytics']['to']);
        $this->assertSame(2, $changes['texts:en']['count'], 'the title and one description, not the texts of services that came or went');
        $diffs = array_column($changes['texts:en']['diffs'], null, 'key');
        $this->assertSame(['Cookies, briefly', null], [$diffs['banner.title']['to'], $diffs['banner.title']['name']]);
        $this->assertNotSame('Cookies, briefly', $diffs['banner.title']['from']);
        $this->assertSame(['Shows where we are.', 'Maps'], [$diffs['services.maps.description']['to'], $diffs['services.maps.description']['name']]);
        $this->assertEquals([['key' => 'imprint', 'from' => null, 'to' => 'https://example.com/imprint', 'name' => null]], $changes['links:']['diffs'], 'only the link that changed, with both destinations');
        $this->assertSame(['box', 'bar'], [$changes['layout:']['from'], $changes['layout:']['to']]);
        $this->assertSame(['opt-in', 'opt-out'], [$changes['policy-default:']['from'], $changes['policy-default:']['to']]);
        $this->assertSame(3, $changes['policy-regions:']['count']);
        $this->assertSame(['182', '90'], [$changes['policy-reask:']['from'], $changes['policy-reask:']['to']]);
        $this->assertSame([null, 'bottom-right'], [$changes['settings-button:']['from'], $changes['settings-button:']['to']]);
        $this->assertSame('on', $changes['language-switcher:']['to']);
        $this->assertNull($changes['service-switches:']['to'], 'visitors choose by category only');
        $this->assertSame([null, 'example.com', false], [$changes['shared-consent:']['from'], $changes['shared-consent:']['to'], $changes['shared-consent:']['asksAgain']]);
    }

    #[Test]
    public function a_catalogue_update_reads_as_the_version_the_service_was_updated_to(): void
    {
        $this->fakeCatalog([$this->trackerEntry('1.1.0')]);
        $project = $this->projectFor(ClientRights::ReadOnly);
        $service = Service::factory()->create(['project_id' => $project->id, 'key' => 'tracker', 'name' => 'Tracker', 'catalog_key' => 'tracker', 'catalog_version' => '1.0.0']);
        $this->mutate('projects.publish', ['id' => $project->id])->assertOk();

        app(UpdateCatalogService::class)->execute($service);

        $this->assertSame(
            [['service-updated', 'tracker', 'Tracker', '1.1.0', false]],
            array_map(fn (array $change): array => [$change['type'], $change['key'], $change['name'], $change['to'], $change['asksAgain']], $this->preview($project)['changes']),
        );
    }

    #[Test]
    public function the_review_says_when_a_publish_starts_or_ends_an_experiment(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $this->mutate('projects.publish', ['id' => $project->id])->assertOk();
        $this->mutate('experiments.save', ['projectId' => $project->id, 'split' => 30, 'layout' => 'bar', 'position' => 'top', 'tokens' => [], 'texts' => []])->assertOk();
        $experiment = Experiment::query()->sole();
        $this->mutate('experiments.start', ['id' => $experiment->id])->assertOk();

        $started = $this->preview($project)['changes'];
        $this->assertSame([['experiment-started', 30, false]], array_map(fn (array $change): array => [$change['type'], $change['count'], $change['asksAgain']], $started));

        $this->mutate('projects.publish', ['id' => $project->id])->assertOk();
        $this->assertTrue($this->preview($project)['unchanged'], 'the version an experiment started in is a stamp, not a change');
        $this->mutate('experiments.stop', ['id' => $experiment->id])->assertOk();

        $this->assertSame(['experiment-stopped'], array_column($this->preview($project)['changes'], 'type'));
    }

    #[Test]
    public function the_review_says_where_the_settings_button_moves_and_how_far_from_the_corner(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $project->update(['theme' => [...$project->theme, 'settingsButton' => 'bottom-left']]);
        $this->mutate('projects.publish', ['id' => $project->id])->assertOk();

        $project->update(['theme' => [...$project->theme, 'settingsButton' => 'edge-right', 'settingsButtonMargin' => [0, 80]]]);
        $described = fn (): array => array_map(fn (array $change): array => [$change['type'], $change['key'], $change['to'], $change['asksAgain']], $this->preview($project)['changes']);
        $this->assertSame([['settings-button', null, 'edge-right', false], ['settings-button-margin', 'edge-right', '0,80', false]], $described());

        $this->mutate('projects.publish', ['id' => $project->id])->assertOk();
        $project->update(['theme' => [...$project->theme, 'settingsButtonIcon' => 'cookie']]);
        $this->assertSame([['settings-button-icon', null, 'cookie', false]], $described());

        $project->update(['theme' => [...$project->theme, 'settingsButton' => 'link']]);
        $this->assertSame([['settings-button', null, null, false]], $described(), 'a link publishes no button, so its margins go without a line');
    }

    #[Test]
    public function a_request_waiting_for_the_client_is_described_against_the_live_version(): void
    {
        $project = $this->projectFor(ClientRights::Approve);
        $first = $this->mutate('projects.publish', ['id' => $project->id])->assertJsonPath('result.status', 'pending')->json('result.id');

        $waiting = $this->preview($project);
        $this->assertSame([], $waiting['pendingChanges']);
        $this->assertTrue($waiting['pendingAsksAgain'], 'a first publish asks everyone');
        $this->assertTrue($waiting['unchanged'], 'the request already holds the project as it is');

        $this->actingAs($this->clientPerson($project->client));
        $this->mutate('projects.approve', ['id' => $first])->assertOk();
        $this->actingAs($this->admin);
        app(CurrentTeam::class)->forget();

        $project->update(['texts' => ['de' => ['banner.title' => 'Datenschutz']]]);
        $this->assertFalse($this->preview($project)['unchanged']);
        $this->mutate('projects.publish', ['id' => $project->id])->assertJsonPath('result.status', 'pending');
        Service::factory()->create(['project_id' => $project->id, 'key' => 'ga4']);

        $preview = $this->preview($project);
        $this->assertSame(['texts'], array_column($preview['pendingChanges'], 'type'));
        $this->assertFalse($preview['pendingAsksAgain']);
        $this->assertEqualsCanonicalizing(['texts', 'service-added'], array_column($preview['changes'], 'type'));
        $this->assertFalse($preview['unchanged'], 'the project moved on from the request');
        $this->assertSame(1, $preview['live']['config']['version']);
        $this->assertNotContains('ga4', array_column($preview['pending']['config']['services'], 'key'), 'the client sees the banner they are asked to approve, not the project as it is now');
        $this->assertContains('ga4', array_column($preview['config']['services'], 'key'));
    }

    /** The preview as the client gets it. */
    private function preview(Project $project): mixed
    {
        return $this->postJson('/rq/subscribe', ['query' => 'projects.preview', 'args' => ['projectId' => $project->id]])->assertOk()->json('result');
    }
}
