<?php

declare(strict_types=1);

namespace Tests\Feature\Tcf;

use App\Data\TcfSettingData;
use App\Enums\ClientRights;
use App\Models\Project;
use App\Models\Service;
use App\Models\TcfList;
use App\Models\TcfSetting;
use App\Mutations\TcfSetting\UpdateTcfSetting;
use App\Queries\TcfSetting\ShowTcfSetting;
use App\Queries\TcfSetting\VendorsTcfSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Facades\Reactive;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\SyncsVendorList;
use Tests\TestCase;

#[CoversClass(ShowTcfSetting::class)]
#[CoversClass(VendorsTcfSetting::class)]
#[CoversClass(UpdateTcfSetting::class)]
final class TcfSettingsTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;
    use SyncsVendorList;

    private Project $project;

    private Service $ads;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createAndActAs(role: 'admin');
        $this->project = $this->projectFor(ClientRights::Edit);
        $this->ads = Service::factory()->in('marketing')->create(['project_id' => $this->project->id, 'key' => 'ads']);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function args(array $changes = []): array
    {
        return [
            'projectId' => $this->project->id,
            'version' => 0,
            'enabled' => true,
            'vendors' => [755, 8, 21],
            'publisherCountryCode' => 'AT',
            'services' => [['id' => $this->ads->id, 'tcfVendor' => 755]],
            ...$changes,
        ];
    }

    #[Test]
    public function the_first_save_creates_the_settings_and_links_the_service_to_its_vendor(): void
    {
        $this->syncVendorList();

        $this->mutate('tcfSettings.update', $this->args())
            ->assertOk()
            ->assertJsonPath('result.enabled', true)
            ->assertJsonPath('result.vendors', [8, 21, 755])
            ->assertJsonPath('result.version', 1)
            ->assertJsonPath('result.cmpId', self::TEST_CMP_ID)
            ->assertJsonPath('result.gvlVersion', 172)
            ->assertJsonPath('result.services.0.tcfVendor', 755);

        $this->assertSame(755, $this->ads->fresh()?->tcf_vendor);
        $this->mutate('tcfSettings.update', $this->args(['version' => 1, 'enabled' => false]))->assertOk()->assertJsonPath('result.version', 2);
        $this->mutate('tcfSettings.update', $this->args(['version' => 1]))->assertStatus(409);
        $this->mutate('tcfSettings.update', $this->args(['version' => 0]))->assertStatus(409);
    }

    #[Test]
    public function the_tab_says_what_iabs_cmp_list_knows_of_the_cmp_id(): void
    {
        $this->enableTcf();
        $this->postJson('/rq/subscribe', ['query' => 'tcfSettings.show', 'args' => ['projectId' => $this->project->id]])->assertOk()->assertJsonPath('result.cmpListed', 'unsynced');
        // The CMP ID is the installation's configuration, which no push follows.
        $listed = fn (): string => TcfSettingData::fromProject($this->project)->cmpListed;

        TcfList::store(TcfList::CMPS, now(), [2 => ['name' => 'AppConsent', 'deletedDate' => null]]);
        $this->assertSame('test', $listed());

        config(['crumb.tcf.cmp_id' => 2]);
        $this->assertSame('listed', $listed());
        config(['crumb.tcf.cmp_id' => 7]);
        $this->assertSame('unlisted', $listed());
        TcfList::store(TcfList::CMPS, now(), [7 => ['name' => 'Gone', 'deletedDate' => now()->subDay()->toIso8601String()]]);
        $this->assertSame('deleted', $listed());
    }

    #[Test]
    public function turning_tcf_on_needs_a_cmp_id_for_the_installation(): void
    {
        $this->syncVendorList();
        config(['crumb.tcf.cmp_id' => null]);

        $this->mutate('tcfSettings.update', $this->args())->assertUnprocessable()->assertJsonValidationErrors('enabled');
        // Vendors can still be chosen with TCF off.
        $this->mutate('tcfSettings.update', $this->args(['enabled' => false]))->assertOk();
        $this->assertFalse(TcfSetting::query()->sole()->enabled);
    }

    #[Test]
    public function vendors_come_from_the_current_list_and_a_service_only_belongs_to_a_selected_one(): void
    {
        $this->syncVendorList();

        $this->mutate('tcfSettings.update', $this->args(['vendors' => [755, 99999]]))->assertUnprocessable()->assertJsonValidationErrors('vendors');
        $this->mutate('tcfSettings.update', $this->args(['vendors' => []]))->assertUnprocessable()->assertJsonValidationErrors('vendors');
        $this->mutate('tcfSettings.update', $this->args(['publisherCountryCode' => null]))->assertUnprocessable()->assertJsonValidationErrors('publisherCountryCode');
        $this->mutate('tcfSettings.update', $this->args(['vendors' => [8]]))->assertUnprocessable()->assertJsonValidationErrors('services');
        $other = Service::factory()->create();
        $this->mutate('tcfSettings.update', $this->args(['services' => [['id' => $other->id, 'tcfVendor' => null]]]))->assertUnprocessable()->assertJsonValidationErrors('services');

        $this->assertSame(0, TcfSetting::query()->count());
        $this->assertNull($this->ads->fresh()?->tcf_vendor);
    }

    #[Test]
    public function turning_tcf_on_needs_a_synced_vendor_list(): void
    {
        $this->enableTcf();

        $this->mutate('tcfSettings.update', $this->args())->assertUnprocessable()->assertJsonValidationErrors('enabled');
    }

    #[Test]
    public function show_reports_an_unsaved_project_and_pushes_a_save(): void
    {
        $this->syncVendorList();

        $this->postJson('/rq/subscribe', ['query' => 'tcfSettings.show', 'args' => ['projectId' => $this->project->id]])
            ->assertOk()
            ->assertJsonPath('result.version', 0)
            ->assertJsonPath('result.enabled', false)
            ->assertJsonPath('result.gvlVersion', 172)
            ->assertJsonPath('result.services.0.key', 'ads');

        Reactive::fake();
        $this->actingAsSubscriber(auth()->user(), 'tcfSettings.show', ['projectId' => $this->project->id]);
        $this->mutate('tcfSettings.update', $this->args())->assertOk();

        Reactive::assertPushed('tcfSettings.show', fn (mixed $result): bool => $result['enabled'] === true && $result['vendors'] === [8, 21, 755]);
    }

    #[Test]
    public function vendors_lists_the_current_lists_vendors_by_id(): void
    {
        $this->postJson('/rq/subscribe', ['query' => 'tcfSettings.vendors'])->assertOk()->assertJsonCount(0, 'result');

        $this->syncVendorList();

        $result = $this->postJson('/rq/subscribe', ['query' => 'tcfSettings.vendors'])->assertOk()->json('result');
        $this->assertSame([1, 2, 8, 21, 52, 755], array_column($result, 'id'));
        $this->assertSame('Google Advertising Products', $result[5]['name']);
    }

    #[Test]
    public function a_read_only_client_sees_the_settings_and_changes_nothing(): void
    {
        $this->syncVendorList();
        $readOnly = $this->projectFor(ClientRights::ReadOnly);
        $this->actingAs($this->clientPerson($readOnly->client));

        $this->postJson('/rq/subscribe', ['query' => 'tcfSettings.show', 'args' => ['projectId' => $readOnly->id]])->assertOk();
        $this->mutate('tcfSettings.update', $this->args(['projectId' => $readOnly->id, 'services' => []]))->assertForbidden();
        $this->postJson('/rq/subscribe', ['query' => 'tcfSettings.show', 'args' => ['projectId' => $this->project->id]])->assertForbidden();

        $this->assertSame(0, TcfSetting::query()->withoutTeamScope()->count());
    }
}
