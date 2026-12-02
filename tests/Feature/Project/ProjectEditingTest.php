<?php

declare(strict_types=1);

namespace Tests\Feature\Project;

use App\Actions\Projects\CopyProjectSettings;
use App\Enums\ClientRights;
use App\Enums\TranslationState;
use App\Models\Category;
use App\Models\Client;
use App\Models\ManagedScript;
use App\Models\Project;
use App\Models\Service;
use App\Mutations\Category\CreateCategory;
use App\Mutations\Category\DeleteCategory;
use App\Mutations\Category\UpdateCategory;
use App\Mutations\Project\CreateProject;
use App\Mutations\Project\DeleteProject;
use App\Mutations\Project\UpdateProject;
use App\Mutations\Project\UpdateProjectPolicy;
use App\Mutations\Project\UpdateProjectTexts;
use App\Mutations\Project\UpdateProjectTheme;
use App\Mutations\Service\CreateService;
use App\Mutations\Service\DeleteService;
use App\Mutations\Service\UpdateService;
use App\Queries\Project\ListProjects;
use App\Queries\Project\ListProjectServices;
use App\Queries\Project\ListTextSources;
use App\Queries\Project\PreviewProject;
use App\Queries\Project\ShowProject;
use App\Queries\Service\ListCatalog;
use App\Support\Theme;
use App\Support\Translations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Facades\Reactive;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\CopiesLocales;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(CreateProject::class)]
#[CoversClass(CopyProjectSettings::class)]
#[CoversClass(UpdateProject::class)]
#[CoversClass(DeleteProject::class)]
#[CoversClass(UpdateProjectPolicy::class)]
#[CoversClass(UpdateProjectTheme::class)]
#[CoversClass(UpdateProjectTexts::class)]
#[CoversClass(CreateCategory::class)]
#[CoversClass(UpdateCategory::class)]
#[CoversClass(DeleteCategory::class)]
#[CoversClass(CreateService::class)]
#[CoversClass(UpdateService::class)]
#[CoversClass(DeleteService::class)]
#[CoversClass(ListProjects::class)]
#[CoversClass(ShowProject::class)]
#[CoversClass(ListProjectServices::class)]
#[CoversClass(PreviewProject::class)]
#[CoversClass(ListTextSources::class)]
#[CoversClass(ListCatalog::class)]
#[CoversClass(Theme::class)]
final class ProjectEditingTest extends TestCase
{
    use CopiesLocales;
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakePublishing();
        $this->createAndActAs(role: 'member');
    }

    #[Test]
    public function a_new_project_has_the_fixed_categories_every_shipped_locale_and_a_key(): void
    {
        $client = Client::factory()->create();

        $result = $this->mutate('projects.create', ['clientId' => $client->id, 'name' => 'Shop', 'domains' => ['shop.example.com'], 'defaultLocale' => 'de'])
            ->assertOk()
            ->assertJsonPath('result.locales', Translations::LOCALES)
            ->assertJsonPath('result.policyDefault', 'opt-in')
            ->assertJsonPath('result.liveVersion', null)
            ->json('result');

        $this->assertMatchesRegularExpression('/^[a-z0-9]{12}$/', $result['key']);
        $this->assertSame(self::PUBLISH_URL."/p_{$result['key']}.js", $result['pointerUrl']);
        $this->assertSame(Category::FIXED, Category::query()->where('project_id', $result['id'])->orderBy('position')->pluck('key')->all());

        $this->mutate('projects.create', ['clientId' => $client->id, 'name' => 'Shop', 'domains' => ['https://shop.example.com/'], 'defaultLocale' => 'xx'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['domains.0', 'defaultLocale']);
    }

    #[Test]
    public function a_new_project_shows_the_settings_button_unless_it_copies_a_theme(): void
    {
        $from = Project::factory()->create();
        $args = ['clientId' => $from->client_id, 'name' => 'Shop', 'domains' => [], 'defaultLocale' => 'de'];

        $this->mutate('projects.create', $args)->assertOk()->assertJsonPath('result.settingsButton', 'bottom-left');
        $this->mutate('projects.create', [...$args, 'copyFrom' => $from->id, 'copy' => ['theme']])->assertOk()->assertJsonPath('result.settingsButton', null);
    }

    #[Test]
    public function a_new_project_copies_the_chosen_groups_from_another_project(): void
    {
        $from = Project::factory()->create([
            'theme' => ['layout' => 'bar', 'position' => 'top', 'tokens' => ['primary' => '#0f6b5c'], 'css' => ''],
            'policy_default' => 'opt-out',
            'texts' => ['en' => ['banner.title' => 'Hello', 'services.matomo.description' => 'Counts', 'services.ga.description' => 'Tags']],
        ]);
        $custom = Category::factory()->create(['project_id' => $from->id, 'key' => 'social']);
        Service::factory()->create(['project_id' => $from->id, 'category_id' => $custom->id, 'key' => 'matomo']);
        $script = ManagedScript::factory()->create(['service_id' => Service::factory()->create(['project_id' => $from->id, 'key' => 'ga'])->id]);
        $args = ['clientId' => $from->client_id, 'name' => 'Second shop', 'domains' => [], 'defaultLocale' => 'de', 'copyFrom' => $from->id];

        $id = $this->mutate('projects.create', [...$args, 'copy' => ['theme', 'services', 'texts']])
            ->assertOk()
            ->assertJsonPath('result.layout', 'bar')
            ->assertJsonPath('result.policyDefault', 'opt-in')
            ->json('result.id');

        $this->assertSame(['matomo'], Service::query()->where('project_id', $id)->pluck('key')->all());
        $this->assertSame('social', Service::query()->where('project_id', $id)->firstOrFail()->category?->key);
        $this->assertSame(['en' => ['banner.title' => 'Hello', 'services.matomo.description' => 'Counts']], Project::query()->findOrFail($id)->texts);
        $this->assertSame(0, ManagedScript::query()->where('project_id', $id)->count());

        $id = $this->mutate('projects.create', [...$args, 'copy' => ['scripts', 'policy']])->assertOk()->assertJsonPath('result.policyDefault', 'opt-out')->json('result.id');
        $copied = ManagedScript::query()->where('project_id', $id)->firstOrFail();
        $this->assertSame([$script->parameters, 'ga'], [$copied->parameters, $copied->service?->key]);
        $this->assertNotSame($script->service_id, $copied->service_id);

        $this->mutate('projects.create', [...$args, 'copy' => ['secrets']])->assertJsonValidationErrors('copy.0');
    }

    #[Test]
    public function the_settings_keep_the_default_locale_among_the_locales(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $args = ['id' => $project->id, 'version' => 1, 'name' => 'Renamed', 'domains' => ['www.example.com'], 'privacyPolicyUrl' => 'https://example.com/privacy'];

        $this->mutate('projects.update', [...$args, 'defaultLocale' => 'de', 'locales' => ['en']])->assertJsonValidationErrors('defaultLocale');
        $this->mutate('projects.update', [...$args, 'defaultLocale' => 'en', 'locales' => ['en']])->assertOk()->assertJsonPath('result.version', 2);
        $this->mutate('projects.update', [...$args, 'defaultLocale' => 'en', 'locales' => ['en']])->assertStatus(409);
    }

    #[Test]
    public function consent_is_shared_only_across_a_domain_every_project_domain_is_under(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $args = fn (array $settings): array => [
            'id' => $project->id, 'version' => $project->fresh()?->version, 'name' => 'Shop', 'defaultLocale' => 'en', 'locales' => ['en'],
            'domains' => ['example.com', 'shop.example.com'], ...$settings,
        ];

        $this->mutate('projects.update', $args(['cookieDomain' => 'https://example.com']))->assertJsonValidationErrors('cookieDomain');
        $this->mutate('projects.update', $args(['cookieDomain' => 'shop.example.com']))
            ->assertJsonValidationErrors(['cookieDomain' => 'example.com is not under this domain. Every domain of the project has to be.']);
        $this->mutate('projects.update', $args(['domains' => ['shop.example.com', 'example.de'], 'cookieDomain' => 'example.com']))->assertJsonValidationErrors('cookieDomain');

        $this->mutate('projects.update', $args(['cookieDomain' => 'example.com']))->assertOk()->assertJsonPath('result.cookieDomain', 'example.com');
        $this->assertSame('example.com', $project->fresh()?->cookie_domain);
        $this->mutate('projects.update', $args(['cookieDomain' => null]))->assertOk()->assertJsonPath('result.cookieDomain', null);
    }

    #[Test]
    public function the_eea_uk_and_switzerland_stay_opt_in(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $args = fn (array $policy): array => ['id' => $project->id, 'version' => $project->fresh()?->version, 'reaskAfterRejectDays' => 182, ...$policy];

        $this->mutate('projects.updatePolicy', $args(['policyDefault' => 'opt-in', 'policyRegions' => [['region' => 'AT', 'mode' => 'opt-out']]]))->assertJsonValidationErrors('policyRegions');
        $this->mutate('projects.updatePolicy', $args(['policyDefault' => 'opt-out', 'policyRegions' => [['region' => 'EEA', 'mode' => 'opt-in']]]))->assertJsonValidationErrors('policyDefault');
        $this->mutate('projects.updatePolicy', $args(['policyDefault' => 'opt-in', 'policyRegions' => [['region' => 'Europe', 'mode' => 'opt-in']]]))->assertJsonValidationErrors('policyRegions.0.region');

        $this->mutate('projects.updatePolicy', $args(['policyDefault' => 'opt-out', 'policyRegions' => [
            ['region' => 'UK', 'mode' => 'opt-in'], ['region' => 'EEA', 'mode' => 'opt-in'], ['region' => 'CH', 'mode' => 'opt-in'], ['region' => 'US-CA', 'mode' => 'opt-out'],
        ]]))->assertOk()->assertJsonPath('result.policyRegions.0', ['region' => 'CH', 'mode' => 'opt-in']);

        // assertEquals: MySQL's JSON type keeps no key order.
        $this->assertEquals(['CH' => 'opt-in', 'EEA' => 'opt-in', 'UK' => 'opt-in', 'US-CA' => 'opt-out'], $project->fresh()?->policy_regions);
    }

    #[Test]
    public function the_theme_editor_enforces_the_guardrails(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $theme = fn (array $theme): array => ['id' => $project->id, 'version' => $project->fresh()?->version, 'layout' => 'box', 'position' => 'bottom-right', ...$theme];

        $this->mutate('projects.updateTheme', $theme(['layout' => 'bar', 'position' => 'center']))->assertJsonValidationErrors('position');
        // Light grey on white: 1.6:1.
        $this->mutate('projects.updateTheme', $theme(['tokens' => ['primary' => '#cccccc']]))->assertJsonValidationErrors('tokens.primary');
        $this->mutate('projects.updateTheme', $theme(['tokens' => ['background' => '#111111', 'text' => '#333333']]))->assertJsonValidationErrors('tokens.text');
        $this->mutate('projects.updateTheme', $theme(['tokens' => ['text' => '#00000080']]))->assertJsonValidationErrors('tokens.text');
        $this->mutate('projects.updateTheme', $theme(['tokens' => ['primary' => '#ZZZ']]))->assertJsonValidationErrors('tokens.primary');
        $this->mutate('projects.updateTheme', $theme(['css' => '.layer { background: url(https://tracker.example/x.png) }']))->assertJsonValidationErrors('css');
        $this->mutate('projects.updateTheme', $theme(['css' => '.button { transition: all 1s }']))->assertJsonValidationErrors('css');

        $this->mutate('projects.updateTheme', $theme(['layout' => 'bar', 'position' => 'top', 'tokens' => ['primary' => '#0f6b5c', 'radius' => '2px'], 'css' => ' .title { font-weight: 600 } ']))
            ->assertOk()
            ->assertJsonPath('result.tokens.primary', '#0f6b5c');

        $this->assertEquals(['layout' => 'bar', 'position' => 'top', 'tokens' => ['primary' => '#0f6b5c', 'radius' => '2px'], 'css' => '.title { font-weight: 600 }'], $project->fresh()?->theme);
    }

    #[Test]
    public function the_settings_button_sits_in_a_bottom_corner_or_against_an_edge_or_gives_way_to_a_link(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $theme = fn (?string $trigger, ?array $margin = null): array => ['id' => $project->id, 'version' => $project->fresh()?->version, 'layout' => 'box', 'position' => 'bottom-right', 'settingsButton' => $trigger, 'settingsButtonMargin' => $margin];
        $stored = ['layout' => 'box', 'position' => 'bottom-right', 'tokens' => [], 'css' => ''];

        $this->mutate('projects.updateTheme', $theme('top-left'))->assertJsonValidationErrors('settingsButton');
        $this->mutate('projects.updateTheme', $theme('bottom-left', [201, 0]))->assertJsonValidationErrors('settingsButtonMargin.0');
        $this->mutate('projects.updateTheme', $theme('bottom-left', [0, 601]))->assertJsonValidationErrors('settingsButtonMargin.1');
        $this->mutate('projects.updateTheme', $theme('bottom-left', [-1, 12]))->assertJsonValidationErrors('settingsButtonMargin.0');
        $this->mutate('projects.updateTheme', $theme('bottom-left', [12]))->assertJsonValidationErrors('settingsButtonMargin');

        $this->mutate('projects.updateTheme', $theme('bottom-left'))->assertOk()->assertJsonPath('result.settingsButton', 'bottom-left');
        // assertEquals: MySQL's JSON type keeps no key order.
        $this->assertEquals([...$stored, 'settingsButton' => 'bottom-left'], $project->fresh()?->theme);

        $this->mutate('projects.updateTheme', $theme('edge-right', [200, 600]))->assertOk()->assertJsonPath('result.settingsButtonMargin', [200, 600]);
        $this->assertEquals([...$stored, 'settingsButton' => 'edge-right', 'settingsButtonMargin' => [200, 600]], $project->fresh()?->theme);

        $this->mutate('projects.updateTheme', [...$theme('edge-right'), 'settingsButtonIcon' => 'star'])->assertJsonValidationErrors('settingsButtonIcon');
        $this->mutate('projects.updateTheme', [...$theme('edge-right'), 'settingsButtonIcon' => 'cookie'])->assertOk()->assertJsonPath('result.settingsButtonIcon', 'cookie');
        $this->assertEquals([...$stored, 'settingsButton' => 'edge-right', 'settingsButtonIcon' => 'cookie'], $project->fresh()?->theme);

        // A link or no trigger at all has no button to place.
        $this->mutate('projects.updateTheme', $theme('link', [24, 24]))->assertOk()->assertJsonPath('result.settingsButtonMargin', null);
        $this->assertEquals([...$stored, 'settingsButton' => 'link'], $project->fresh()?->theme);
        $this->mutate('projects.updateTheme', $theme(null))->assertOk()->assertJsonPath('result.settingsButton', null);
        $this->assertEquals($stored, $project->fresh()?->theme);
    }

    #[Test]
    public function a_theme_keeps_its_button_style_and_dark_colours_within_the_guardrails(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $theme = fn (array $tokens): array => ['id' => $project->id, 'version' => $project->fresh()?->version, 'layout' => 'box', 'position' => 'bottom-right', 'tokens' => $tokens];

        $this->mutate('projects.updateTheme', $theme(['buttons' => 'ghost']))->assertJsonValidationErrors('tokens.buttons');
        // The light teal on the dark default background passes; the light one there would not (2.6:1).
        $this->mutate('projects.updateTheme', $theme(['primary' => '#0f6b5c', 'dark' => ['primary' => '#0f6b5c']]))->assertJsonValidationErrors('tokens.dark.primary');
        // A white light background stays in dark mode under the dark default text.
        $this->mutate('projects.updateTheme', $theme(['background' => '#ffffff', 'dark' => ['primary' => '#63c7b2']]))->assertJsonValidationErrors('tokens.dark.text');

        $this->mutate('projects.updateTheme', $theme(['buttons' => 'outline', 'primary' => '#0f6b5c', 'dark' => ['primary' => '#63c7b2', 'text' => null]]))
            ->assertOk()
            ->assertJsonPath('result.tokens.dark.primary', '#63c7b2');

        $this->assertEquals(['buttons' => 'outline', 'primary' => '#0f6b5c', 'dark' => ['primary' => '#63c7b2']], $project->fresh()?->theme['tokens']);
    }

    #[Test]
    public function custom_css_may_call_no_function_that_loads_a_resource(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $theme = fn (string $css): array => ['id' => $project->id, 'version' => $project->fresh()?->version, 'layout' => 'box', 'position' => 'bottom-right', 'css' => $css];

        foreach ([
            '.layer { background-image: image-set("https://tracker.example/x.png" 1x) }',
            '.layer { background-image: -webkit-image-set("https://tracker.example/x.png" 1x) }',
            '.layer { background-image: IMAGE("https://tracker.example/x.png") }',
            '.layer { background-image: cross-fade("https://tracker.example/x.png", red 50%) }',
            '.layer { background-image: src("https://tracker.example/x.png") }',
            '.layer { content: attr(data-x) }',
        ] as $css) {
            $this->mutate('projects.updateTheme', $theme($css))->assertJsonValidationErrors('css');
        }

        $this->mutate('projects.updateTheme', $theme('.layer:not(.inline) { background: linear-gradient(rgb(0 0 0 / 5%), transparent); padding: calc(var(--crumb-spacing) * 2) }'))->assertOk();
    }

    #[Test]
    public function text_overrides_name_known_texts_and_an_empty_one_falls_back_to_the_shipped_text(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        Service::factory()->create(['project_id' => $project->id, 'key' => 'ga4']);
        $texts = fn (string $locale, array $texts): array => ['id' => $project->id, 'version' => $project->fresh()?->version, 'locale' => $locale, 'texts' => $texts];

        $this->mutate('projects.updateTexts', $texts('en', ['banner.nope' => 'x']))->assertJsonValidationErrors('texts.banner.nope');
        $this->mutate('projects.updateTexts', $texts('fr', ['banner.title' => 'x']))->assertJsonValidationErrors('locale');

        $this->mutate('projects.updateTexts', $texts('en', ['banner.title' => 'Cookies', 'banner.save' => '', 'services.ga4.description' => 'Counts us.']))->assertOk();
        $this->assertSame(['en' => ['banner.title' => 'Cookies', 'services.ga4.description' => 'Counts us.']], $project->fresh()?->texts);

        $preview = $this->postJson('/rq/subscribe', ['query' => 'projects.preview', 'args' => ['projectId' => $project->id]])->assertOk()->json('result');
        $this->assertSame('Cookies', $preview['locales']['en']['banner']['title']);
        $this->assertSame('Save choices', $preview['locales']['en']['banner']['save']);
        $this->assertSame('Counts us.', $preview['locales']['en']['services']['ga4']['description']);
        $this->assertNotSame('Cookies', $preview['locales']['de']['banner']['title']);
        $this->assertTrue($preview['asksAgain']);
        $this->assertSame(1, $preview['nextVersion']);
    }

    #[Test]
    public function services_come_from_the_catalogue_with_their_shipped_descriptions(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $entries = $this->postJson('/rq/subscribe', ['query' => 'services.catalog'])->assertOk()->json('result');
        $this->assertIsArray($entries);
        $ga = array_column($entries, null, 'key')['google-analytics'];
        $analytics = $project->categories()->where('key', $ga['category'])->value('id');

        $created = $this->mutate('services.create', [...$ga, 'projectId' => $project->id, 'categoryId' => $analytics, 'key' => 'ga4', 'catalogKey' => 'google-analytics'])
            ->assertOk()
            ->json('result');
        $this->mutate('services.create', [...$ga, 'projectId' => $project->id, 'categoryId' => $analytics, 'key' => 'ga4', 'catalogKey' => null])->assertJsonValidationErrors('key');
        $this->mutate('services.create', [...$ga, 'projectId' => $project->id, 'categoryId' => $analytics, 'key' => 'bad', 'catalogKey' => null, 'cookies' => [['name' => 'a=b', 'retentionDays' => 1]]])
            ->assertJsonValidationErrors('cookies.0.name');

        $preview = $this->postJson('/rq/subscribe', ['query' => 'projects.preview', 'args' => ['projectId' => $project->id]])->json('result');
        $this->assertStringStartsWith('Misst', $preview['locales']['de']['services']['ga4']['description']);
        $this->assertSame(['analytics_storage'], $preview['config']['services'][0]['consentMode']);

        $marketing = $project->categories()->where('key', 'marketing')->value('id');
        $this->mutate('services.update', [...$ga, 'id' => $created['id'], 'version' => 1, 'categoryId' => $marketing])->assertOk()->assertJsonPath('result.categoryId', $marketing);
        $this->mutate('services.delete', ['id' => $created['id']])->assertOk();
        $this->assertSame(0, Service::query()->count());
    }

    #[Test]
    public function categories_can_be_added_and_emptied_ones_removed_but_never_necessary(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $necessary = $project->categories()->where('key', 'necessary')->firstOrFail();
        $marketing = $project->categories()->where('key', 'marketing')->firstOrFail();
        Service::factory()->in('marketing')->create(['project_id' => $project->id]);

        $custom = $this->mutate('categories.create', ['projectId' => $project->id, 'key' => 'social', 'name' => 'Social media', 'description' => 'Share buttons.'])
            ->assertOk()
            ->json('result');
        $this->mutate('categories.create', ['projectId' => $project->id, 'key' => 'social', 'name' => 'Again', 'description' => 'Again.'])->assertJsonValidationErrors('key');

        $this->mutate('categories.update', ['id' => $necessary->id, 'preselected' => false])->assertOk()->assertJsonPath('result.preselected', true);
        $this->mutate('categories.update', ['id' => $custom['id'], 'preselected' => true, 'name' => 'Social'])->assertJsonPath('result.name', 'Social');
        $this->mutate('categories.delete', ['id' => $necessary->id])->assertJsonValidationErrors('id');
        $this->mutate('categories.delete', ['id' => $marketing->id])->assertJsonValidationErrors('id');
        $this->mutate('categories.delete', ['id' => $custom['id']])->assertOk();

        $this->assertSame(['necessary', 'functional', 'analytics', 'marketing'], $project->categories()->pluck('key')->all());
    }

    #[Test]
    public function the_lists_push_when_a_project_or_its_services_change(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        Reactive::fake();

        $this->actingAsSubscriber($this->user, 'projects.list', ['clientId' => null]);
        $this->actingAsSubscriber($this->user, 'projects.services', ['projectId' => $project->id]);

        Service::factory()->create(['project_id' => $project->id, 'key' => 'pushed']);
        $project->update(['name' => 'Pushed']);

        Reactive::assertPushed('projects.services', fn (mixed $result): bool => $result['services'][0]['key'] === 'pushed');
        Reactive::assertPushed('projects.list', fn (mixed $result): bool => $result[0]['name'] === 'Pushed');
    }

    #[Test]
    public function only_the_agency_deletes_a_project_and_its_rows_go_with_it(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        Service::factory()->create(['project_id' => $project->id]);

        $this->mutate('projects.delete', ['id' => $project->id])->assertOk();

        $this->assertSame([0, 0, 0], [Project::query()->count(), Service::query()->count(), Category::query()->count()]);
    }

    #[Test]
    public function the_text_sources_list_every_shipped_locale(): void
    {
        $this->postJson('/rq/subscribe', ['query' => 'projects.textSources'])
            ->assertOk()
            ->assertJsonCount(count(Translations::LOCALES), 'result')
            ->assertJsonPath('result.3.locale', 'de')
            ->assertJsonPath('result.3.reviewed', false)
            ->assertJsonPath('result.3.drafts', [])
            ->assertJsonPath('result.3.tcfDrafts', []);
    }

    #[Test]
    public function the_text_sources_name_the_texts_and_tcf_labels_still_drafted_by_ai(): void
    {
        $this->copyLocales();
        app(Translations::class)->write('cs', ['banner.title' => 'Soukromí'], TranslationState::Checked);
        $tcf = "{$this->locales}/tcf/cs.json";
        /** @var array{review: array<string, array{state: string, revision: string}>} $labels */
        $labels = json_decode((string) file_get_contents($tcf), true, 512, JSON_THROW_ON_ERROR);
        $labels['review'] = array_map(fn (array $entry): array => [...$entry, 'state' => 'checked'], $labels['review']);
        $labels['review']['labels.intro']['state'] = 'ai-draft';
        file_put_contents($tcf, json_encode($labels, JSON_THROW_ON_ERROR));

        /** @var array<int, array{locale: string, drafts: array<int, string>, tcfDrafts: array<int, string>}> $sources */
        $sources = $this->postJson('/rq/subscribe', ['query' => 'projects.textSources'])->assertOk()->json('result');
        $cs = $sources[array_search('cs', array_column($sources, 'locale'), true)];

        $this->assertNotContains('banner.title', $cs['drafts']);
        $this->assertContains('banner.description', $cs['drafts']);
        $this->assertSame(['labels.intro'], $cs['tcfDrafts']);
    }
}
