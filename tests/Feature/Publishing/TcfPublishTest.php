<?php

declare(strict_types=1);

namespace Tests\Feature\Publishing;

use App\Actions\Publishing\Compiled;
use App\Actions\Publishing\CompileProject;
use App\Actions\Publishing\WritePublication;
use App\Actions\Tcf\CompileTcf;
use App\Enums\ClientRights;
use App\Models\Project;
use App\Models\Service;
use App\Models\TcfVendorList;
use App\Support\Theme;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\CopiesLocales;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\SyncsVendorList;
use Tests\TestCase;

#[CoversClass(CompileTcf::class)]
#[CoversClass(CompileProject::class)]
#[CoversClass(Compiled::class)]
#[CoversClass(WritePublication::class)]
#[CoversClass(Theme::class)]
final class TcfPublishTest extends TestCase
{
    use CopiesLocales;
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;
    use SyncsVendorList;

    private Filesystem $disk;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->disk = $this->fakePublishing();
        $this->createAndActAs(role: 'admin');
        $this->syncVendorList();
        $this->project = $this->projectFor(ClientRights::Edit);
        $this->project->update(['privacy_policy_url' => 'https://example.com/privacy', 'theme' => self::TCF_THEME]);
        Service::factory()->create(['project_id' => $this->project->id, 'key' => 'ga4']);
        $ads = Service::factory()->in('marketing')->create(['project_id' => $this->project->id, 'key' => 'ads']);
        $this->saveTcf([8, 21, 755], [['id' => $ads->id, 'tcfVendor' => 755]]);
    }

    /**
     * @param  array<int, int>  $vendors
     * @param  array<int, array{id: string, tcfVendor: int|null}>  $services
     */
    private function saveTcf(array $vendors, array $services = [], bool $enabled = true): void
    {
        $version = $this->project->tcfSetting()->value('version') ?? 0;
        $this->mutate('tcfSettings.update', [
            'projectId' => $this->project->id,
            'version' => $version,
            'enabled' => $enabled,
            'vendors' => $vendors,
            'publisherCountryCode' => 'AT',
            'services' => $services,
        ])->assertOk();
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function publish(): array
    {
        $result = $this->mutate('projects.publish', ['id' => $this->project->id])->assertOk()->json('result');

        return [$result['configVersion'], $result['scopeVersion']];
    }

    #[Test]
    public function a_tcf_project_publishes_its_tcf_config_the_stub_and_the_tcf_chunk(): void
    {
        $this->publish();

        $file = (string) $this->disk->get("p_{$this->project->key}.v1.js");
        $config = json_decode($this->configIn($file), true);
        $this->assertSame(['cmpId' => self::TEST_CMP_ID, 'cmpVersion' => 1, 'gvlVersion' => 172, 'policyVersion' => 5, 'vendors' => [8, 21, 755], 'publisherCountryCode' => 'AT'], $config['tcf']);
        $this->assertSame(['ga4' => null, 'ads' => 755], array_column($config['services'], 'tcfVendor', 'key'));

        $runtime = base_path('tests/Fixtures/runtime/');
        $this->assertStringEndsWith(";\n".file_get_contents("{$runtime}tcf-stub.js")."\n".file_get_contents("{$runtime}loader-tcf.js"), $file);
        $this->assertTrue($this->disk->exists('crumb-tcf.0123456789.js'));

        $this->assertSame([], $this->schemaErrors('Config', $this->configIn($file)));
        foreach (['de', 'en'] as $locale) {
            $this->assertSame([], $this->schemaErrors('LocaleFile', (string) $this->disk->get("l/{$this->project->key}.v1/{$locale}.json")), $locale);
        }
    }

    #[Test]
    public function the_tcf_texts_match_the_fixture_locale_files_compiled_from_the_same_list(): void
    {
        $this->publish();

        foreach (['de', 'en'] as $locale) {
            $published = json_decode((string) $this->disk->get("l/{$this->project->key}.v1/{$locale}.json"), true);
            $fixture = json_decode((string) file_get_contents(base_path("packages/fixtures/locales/tcf/{$locale}.json")), true);
            $this->assertSame($fixture['tcf'], $published['tcf'], $locale);
        }
        $german = json_decode((string) $this->disk->get("l/{$this->project->key}.v1/de.json"), true);
        $this->assertSame('Informationen auf einem Gerät speichern und/oder abrufen', $german['tcf']['purposes']['1']['name'], 'IAB\'s translation');
        $this->assertSame('Use limited data to select content', $german['tcf']['purposes']['11']['name'], 'English where the translation has none');
        $this->assertStringStartsWith('Diese Verarbeitungen können ausschließlich', $german['tcf']['standardTexts']['features'], 'IAB\'s translation of the features text');
    }

    #[Test]
    public function adding_a_vendor_or_a_new_policy_version_asks_again_and_removing_one_does_not(): void
    {
        $this->assertSame([1, 1], $this->publish());

        $this->saveTcf([8, 21, 52, 755]);
        $this->assertSame([2, 2], $this->publish(), 'a vendor added');

        $this->saveTcf([21, 52, 755]);
        $this->assertSame([3, 2], $this->publish(), 'a vendor removed');

        TcfVendorList::query()->update(['policy_version' => 6]);
        $this->assertSame([4, 3], $this->publish(), 'a new TCF policy');

        $this->saveTcf([21, 52, 755], enabled: false);
        $this->assertSame([5, 3], $this->publish(), 'TCF turned off');
        $this->assertNull(json_decode($this->configIn((string) $this->disk->get("p_{$this->project->key}.v5.js")), true)['tcf']);
    }

    #[Test]
    public function each_vendor_links_its_device_storage_disclosure_trimmed_and_refresh_is_kept(): void
    {
        $this->publish();

        $vendors = json_decode((string) $this->disk->get("l/{$this->project->key}.v1/en.json"), true)['tcf']['vendors'];
        $fixture = json_decode((string) file_get_contents(base_path('packages/fixtures/locales/tcf-google/en.json')), true)['tcf']['vendors'];
        $this->assertSame(
            array_column($fixture, 'deviceStorageDisclosureUrl', 'id'),
            array_column($vendors, 'deviceStorageDisclosureUrl', 'id'),
            'vendor 21 starts with a non-breaking space in the GVL',
        );
        $this->assertSame([8 => false, 21 => true, 755 => false], array_column($vendors, 'cookieRefresh', 'id'));
    }

    #[Test]
    public function a_label_a_locale_lacks_is_filled_from_english(): void
    {
        $this->copyLocales();
        $english = json_decode((string) file_get_contents("{$this->locales}/tcf/en.json"), true);
        $english['labels']['specialPurposesNotice'] = 'You cannot object to special purposes.';
        file_put_contents("{$this->locales}/tcf/en.json", json_encode($english));
        $german = json_decode((string) file_get_contents("{$this->locales}/tcf/de.json"), true);
        unset($german['labels']['specialPurposesNotice']);
        file_put_contents("{$this->locales}/tcf/de.json", json_encode($german));

        $this->publish();

        $labels = json_decode((string) $this->disk->get("l/{$this->project->key}.v1/de.json"), true)['tcf']['labels'];
        $this->assertSame('You cannot object to special purposes.', $labels['specialPurposesNotice']);
        $this->assertSame(json_decode((string) file_get_contents(base_path('locales/tcf/de.json')), true)['labels']['intro'], $labels['intro'], 'its own labels stay');
    }

    #[Test]
    public function a_vendor_link_that_is_not_http_never_reaches_the_banner(): void
    {
        $list = TcfVendorList::query()->sole();
        $document = $list->document;
        $document['vendors']['8']['urls'] = [['langId' => 'en', 'privacy' => 'javascript:alert(1)']];
        $document['vendors']['21']['urls'] = [['langId' => 'en', 'privacy' => 'https://www.thetradedesk.com/us/privacy', 'legIntClaim' => 'javascript:alert(1)']];
        $list->update(['document' => $document]);

        $this->publish();

        $vendors = json_decode((string) $this->disk->get("l/{$this->project->key}.v1/en.json"), true)['tcf']['vendors'];
        $this->assertSame([21, 755], array_column($vendors, 'id'));
        $this->assertSame([null, 'https://www.thetradedesk.com/us/privacy'], [$vendors[0]['legIntClaimUrl'], $vendors[0]['privacyUrl']]);
    }

    #[Test]
    public function without_a_cmp_id_nothing_of_tcf_is_published(): void
    {
        config(['crumb.tcf.cmp_id' => null]);

        $this->publish();

        $file = (string) $this->disk->get("p_{$this->project->key}.v1.js");
        $config = json_decode($this->configIn($file), true);
        $this->assertNull($config['tcf']);
        $this->assertSame([null, null], array_column($config['services'], 'tcfVendor'));
        $this->assertStringNotContainsString((string) file_get_contents(base_path('tests/Fixtures/runtime/tcf-stub.js')), $file);
        $this->assertFalse($this->disk->exists('crumb-tcf.0123456789.js'));
        $this->assertArrayNotHasKey('tcf', json_decode((string) $this->disk->get("l/{$this->project->key}.v1/en.json"), true));
    }

    #[Test]
    public function a_tcf_project_shares_consent_across_subdomains_with_a_page_about_the_group(): void
    {
        // The group-scope notice links a page about the sites that share the TC string (0023).
        $this->project->update(['cookie_domain' => 'example.com']);
        $this->mutate('projects.publish', ['id' => $this->project->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['project' => 'TCF with consent shared across subdomains needs the page about the group of sites']);
        $this->assertSame([], $this->disk->allFiles());

        $this->mutate('projects.update', [
            'id' => $this->project->id, 'version' => $this->project->refresh()->version, 'name' => $this->project->name,
            'domains' => ['www.example.com', 'shop.example.com'], 'defaultLocale' => 'en', 'locales' => ['en', 'de'],
            'privacyPolicyUrl' => 'https://example.com/privacy', 'cookieDomain' => 'example.com', 'groupUrl' => 'https://example.com/our-sites',
        ])->assertOk()->assertJsonPath('result.groupUrl', 'https://example.com/our-sites');
        $this->publish();

        $config = $this->configIn((string) $this->disk->get("p_{$this->project->key}.v1.js"));
        $this->assertSame(['example.com', 8], [json_decode($config, true)['cookieDomain'], json_decode($config, true)['tcf']['vendors'][0]]);
        $this->assertSame([], $this->schemaErrors('Config', $config));
        $english = (string) $this->disk->get("l/{$this->project->key}.v1/en.json");
        $this->assertSame('https://example.com/our-sites', json_decode($english, true)['links']['group']);
        $this->assertSame([], $this->schemaErrors('LocaleFile', $english));
    }

    #[Test]
    public function a_tcf_project_without_a_vendor_list_cannot_publish(): void
    {
        TcfVendorList::query()->delete();

        $this->mutate('projects.publish', ['id' => $this->project->id])->assertUnprocessable()->assertJsonValidationErrors('project');
        $this->assertSame([], $this->disk->allFiles());
    }

    #[Test]
    public function a_tcf_project_is_opt_in_in_every_region_whatever_its_policy(): void
    {
        $this->project->update(['policy_default' => 'opt-out', 'policy_regions' => ['US-CA' => 'opt-out', 'BR' => 'opt-out']]);

        $this->publish();
        $policy = json_decode($this->configIn((string) $this->disk->get("p_{$this->project->key}.v1.js")), true)['policy'];
        $this->assertSame(['default' => 'opt-in', 'regions' => ['BR' => 'opt-in', 'US-CA' => 'opt-in']], array_intersect_key($policy, ['default' => 0, 'regions' => 0]));

        $this->saveTcf([8, 21, 755], enabled: false);
        $this->publish();
        $policy = json_decode($this->configIn((string) $this->disk->get("p_{$this->project->key}.v2.js")), true)['policy'];
        $this->assertSame(['opt-out', ['BR' => 'opt-out', 'US-CA' => 'opt-out']], [$policy['default'], $policy['regions']], 'without TCF the policy is the project\'s');
    }

    #[Test]
    public function the_banner_rules_of_tcf_are_publish_problems_the_review_shows(): void
    {
        // A privacy link alone is the publisher's choice, not the confirmation that every page has one.
        $this->project->update(['theme' => ['layout' => 'box', 'position' => 'bottom-right', 'tokens' => ['primary' => '#2f7d6b'], 'css' => '.title { color: red; }', 'settingsButton' => 'link']]);

        $problems = $this->postJson('/rq/subscribe', ['query' => 'projects.preview', 'args' => ['projectId' => $this->project->id]])->assertOk()->json('result.problems');
        $this->assertSame(['projects.problems.tcfLayout', 'projects.problems.tcfSettingsButton', 'projects.problems.tcfContrast', 'projects.problems.tcfCss'], $problems);
        $this->mutate('projects.publish', ['id' => $this->project->id])->assertUnprocessable();

        // #1f5c4f on white is 7.8:1; the agency confirms every page links to the settings.
        $this->project->update(['theme' => ['layout' => 'modal', 'position' => 'center', 'tokens' => ['primary' => '#1f5c4f'], 'css' => '']]);
        $this->mutate('tcfSettings.update', [
            'projectId' => $this->project->id,
            'version' => $this->project->tcfSetting()->value('version'),
            'enabled' => true,
            'vendors' => [8, 21, 755],
            'publisherCountryCode' => 'AT',
            'services' => [],
            'resurfaceLink' => true,
        ])->assertOk()->assertJsonPath('result.resurfaceLink', true);
        $this->assertSame([1, 1], $this->publish());

        $this->saveTcf([8, 21, 755]);
        $this->assertTrue($this->project->tcfSetting()->value('resurface_link'), 'a save without it keeps it');
    }

    #[Test]
    public function the_settings_button_shows_a_cookie_unless_the_project_picked_the_crumb_mark(): void
    {
        $published = function (array $trigger): array {
            $this->project->update(['theme' => ['layout' => 'modal', 'position' => 'center', 'tokens' => [], 'css' => '', ...$trigger]]);

            return $this->postJson('/rq/subscribe', ['query' => 'projects.preview', 'args' => ['projectId' => $this->project->id]])->assertOk()->json('result');
        };

        $this->assertSame('cookie', $published(['settingsButton' => 'edge-left'])['config']['theme']['settingsButtonIcon'] ?? null);
        $this->assertSame('cookie', $published([])['config']['theme']['settingsButtonIcon'] ?? null, 'the runtime shows a button without one in the theme');

        $this->assertArrayNotHasKey('settingsButtonIcon', $published(['settingsButton' => 'bottom-left', 'settingsButtonIcon' => 'crumb'])['config']['theme']);
        $this->publish();
        $this->assertSame([['settings-button-icon', 'cookie']], array_map(fn (array $change): array => [$change['type'], $change['to']], $published(['settingsButton' => 'bottom-left'])['changes']));
    }

    #[Test]
    public function the_main_buttons_need_five_to_one_in_both_modes(): void
    {
        // #3d7f6f on white is 4.7:1, enough for the 4.5:1 of every theme, not for TCF.
        $this->assertGreaterThan(4.5, Theme::buttonContrast(['tokens' => ['primary' => '#3d7f6f']]));
        $this->assertLessThan(Theme::TCF_BUTTON_CONTRAST, Theme::buttonContrast(['tokens' => ['primary' => '#3d7f6f']]));
        $this->assertGreaterThanOrEqual(Theme::TCF_BUTTON_CONTRAST, Theme::buttonContrast(['tokens' => []]), 'the runtime\'s own palette');
        $this->assertLessThan(Theme::TCF_BUTTON_CONTRAST, Theme::buttonContrast(['tokens' => ['primary' => '#1f5c4f', 'dark' => ['primary' => '#2f6f60']]]), 'the dark primary on the dark default');
    }
}
