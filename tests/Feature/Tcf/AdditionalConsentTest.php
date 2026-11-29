<?php

declare(strict_types=1);

namespace Tests\Feature\Tcf;

use App\Actions\Tcf\SyncAtpList;
use App\Enums\ClientRights;
use App\Models\Project;
use App\Models\TcfList;
use App\Models\TcfVendorList;
use App\Queries\TcfSetting\AtpsTcfSetting;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\SyncsVendorList;
use Tests\TestCase;

/** Google's Additional Consent on the server: the provider list, the picker and the compile (B2, B4). */
#[CoversClass(SyncAtpList::class)]
#[CoversClass(TcfList::class)]
#[CoversClass(AtpsTcfSetting::class)]
final class AdditionalConsentTest extends TestCase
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
        $this->artisan('tcf:sync')->expectsOutputToContain('ad tech provider list with 6 providers')->assertSuccessful();
        $this->project = $this->projectFor(ClientRights::Edit);
        $this->project->update(['privacy_policy_url' => 'https://example.com/privacy', 'theme' => self::TCF_THEME]);
    }

    /**
     * @param  array<int, int>  $atps
     */
    private function saveAtps(array $atps): void
    {
        $this->mutate('tcfSettings.update', [
            'projectId' => $this->project->id,
            'version' => $this->project->tcfSetting()->value('version') ?? 0,
            'enabled' => true,
            'vendors' => [8, 755],
            'publisherCountryCode' => 'AT',
            'services' => [],
            'atps' => $atps,
        ])->assertOk();
    }

    /** @return array{0: int, 1: int} */
    private function publish(): array
    {
        $result = $this->mutate('projects.publish', ['id' => $this->project->id])->assertOk()->json('result');

        return [$result['configVersion'], $result['scopeVersion']];
    }

    #[Test]
    public function the_provider_list_is_kept_for_its_max_age_with_name_and_privacy_url(): void
    {
        $this->assertSame(['name' => 'Akamai', 'privacyUrl' => 'http://www.akamai.com/compliance/privacy'], TcfList::atps(null)[70] ?? null);

        $this->travel(6)->days();
        $this->artisan('tcf:sync')->expectsOutputToContain('Ad tech provider list still fresh')->assertSuccessful();
        $this->assertCount(1, Http::recorded(fn (Request $request): bool => $request->url() === self::ATP_URL));
    }

    #[Test]
    public function the_picker_offers_the_providers_the_vendor_list_does_not_have_and_none_is_picked(): void
    {
        // A provider that registered with IAB under the same name takes part through the TC string.
        $list = TcfVendorList::query()->sole();
        $document = $list->document;
        $document['vendors']['52']['name'] = 'Qwarry';
        $list->update(['document' => $document]);

        $atps = $this->postJson('/rq/subscribe', ['query' => 'tcfSettings.atps'])->assertOk()->json('result');
        $this->assertSame([20, 43, 70, 89, 108], array_column($atps, 'id'));
        $this->assertSame(['id' => 89, 'name' => 'Meta', 'privacyUrl' => 'https://www.facebook.com/about/privacy/update'], $atps[3]);

        $this->postJson('/rq/subscribe', ['query' => 'tcfSettings.show', 'args' => ['projectId' => $this->project->id]])
            ->assertOk()->assertJsonPath('result.atps', []);
        $this->mutate('tcfSettings.update', [
            'projectId' => $this->project->id, 'version' => 0, 'enabled' => true, 'vendors' => [755], 'publisherCountryCode' => 'AT', 'services' => [], 'atps' => [89, 2958, 99999],
        ])->assertUnprocessable()->assertJsonValidationErrors(['atps' => 'Not on Google\'s list of ad tech providers outside the Global Vendor List: 2958, 99999.']);
    }

    #[Test]
    public function the_picked_providers_are_compiled_with_their_names_and_adding_one_asks_again(): void
    {
        $this->saveAtps([108, 70, 89]);
        $this->assertSame([1, 1], $this->publish());

        $config = $this->configIn((string) $this->disk->get("p_{$this->project->key}.v1.js"));
        $this->assertSame([70, 89, 108], json_decode($config, true)['tcf']['atps']);
        $this->assertSame([], $this->schemaErrors('Config', $config));
        foreach (['de', 'en'] as $locale) {
            $file = (string) $this->disk->get("l/{$this->project->key}.v1/{$locale}.json");
            $this->assertSame([], $this->schemaErrors('LocaleFile', $file), $locale);
            $this->assertSame(
                json_decode((string) file_get_contents(base_path('packages/fixtures/locales/tcf-google/en.json')), true)['tcf']['atps'],
                json_decode($file, true)['tcf']['atps'],
            );
        }

        $this->saveAtps([70, 89]);
        $this->assertSame([2, 1], $this->publish(), 'a provider removed');
        $this->saveAtps([20, 70, 89]);
        $this->assertSame([3, 2], $this->publish(), 'a provider added');

        $this->saveAtps([]);
        $this->publish();
        $this->assertArrayNotHasKey('atps', json_decode($this->configIn((string) $this->disk->get("p_{$this->project->key}.v4.js")), true)['tcf']);
        $this->assertArrayNotHasKey('atps', json_decode((string) $this->disk->get("l/{$this->project->key}.v4/en.json"), true)['tcf']);
    }
}
