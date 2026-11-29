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
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\SyncsVendorList;
use Tests\TestCase;

#[CoversClass(CompileTcf::class)]
#[CoversClass(CompileProject::class)]
#[CoversClass(Compiled::class)]
#[CoversClass(WritePublication::class)]
final class TcfPublishTest extends TestCase
{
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
        $this->project->update(['privacy_policy_url' => 'https://example.com/privacy']);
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
        $this->assertStringEndsWith(";\n".file_get_contents("{$runtime}tcf-stub.js")."\n".file_get_contents("{$runtime}loader.js"), $file);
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
    public function a_tcf_project_cannot_share_consent_across_subdomains(): void
    {
        // The TC string is stored per origin, so a subdomain could keep an older TCF choice than the shared cookie.
        $this->project->update(['cookie_domain' => 'example.com']);

        $this->mutate('projects.publish', ['id' => $this->project->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['project' => 'Shared consent across subdomains does not work with TCF yet']);
        $this->assertSame([], $this->disk->allFiles());
    }

    #[Test]
    public function a_tcf_project_without_a_vendor_list_cannot_publish(): void
    {
        TcfVendorList::query()->delete();

        $this->mutate('projects.publish', ['id' => $this->project->id])->assertUnprocessable()->assertJsonValidationErrors('project');
        $this->assertSame([], $this->disk->allFiles());
    }
}
