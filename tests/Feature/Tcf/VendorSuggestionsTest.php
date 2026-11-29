<?php

declare(strict_types=1);

namespace Tests\Feature\Tcf;

use App\Enums\ClientRights;
use App\Enums\ScanStatus;
use App\Models\Project;
use App\Models\Service;
use App\Queries\TcfSetting\SuggestionsTcfSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\ScansProjects;
use Tests\Concerns\SyncsVendorList;
use Tests\TestCase;

/** The editor's vendor defaults of 0023: Google and the services' vendors offered, nothing selected. */
#[CoversClass(SuggestionsTcfSetting::class)]
final class VendorSuggestionsTest extends TestCase
{
    use PublishesProjects;
    use RefreshDatabase;
    use ScansProjects;
    use SyncsVendorList;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createAndActAs(role: 'admin');
        $this->syncVendorList();
        $this->project = $this->projectFor(ClientRights::ReadOnly);
    }

    /** @return array<int, array{id: int, name: string, services: array<int, string>, found: bool}> */
    private function suggestions(): array
    {
        return $this->postJson('/rq/subscribe', ['query' => 'tcfSettings.suggestions', 'args' => ['projectId' => $this->project->id]])->assertOk()->json('result');
    }

    #[Test]
    public function google_is_offered_and_nothing_is_selected(): void
    {
        $this->assertEquals([['id' => 755, 'name' => 'Google Advertising Products', 'services' => [], 'found' => false]], $this->suggestions());

        $this->postJson('/rq/subscribe', ['query' => 'tcfSettings.show', 'args' => ['projectId' => $this->project->id]])
            ->assertOk()
            ->assertJsonPath('result.vendors', [])
            ->assertJsonPath('result.vendorWarningAt', 100);
    }

    #[Test]
    public function the_vendors_of_the_projects_services_are_offered_by_link_and_by_company_name(): void
    {
        Service::factory()->create(['project_id' => $this->project->id, 'key' => 'ads', 'catalog_key' => 'google-ads', 'vendor' => 'Google Ireland Limited']);
        Service::factory()->create(['project_id' => $this->project->id, 'key' => 'ttd', 'vendor' => 'The UK Trade Desk Ltd.']);
        Service::factory()->create(['project_id' => $this->project->id, 'key' => 'magnite', 'tcf_vendor' => 52]);
        Service::factory()->create(['project_id' => $this->project->id, 'key' => 'stats', 'vendor' => 'Plausible Insights OÜ']);

        $this->assertSame([[21, ['ttd']], [52, ['magnite']], [755, ['ads']]], array_map(fn (array $vendor): array => [$vendor['id'], $vendor['services']], $this->suggestions()));
    }

    #[Test]
    public function the_vendors_the_last_finished_scan_saw_are_offered(): void
    {
        $older = $this->scanOf($this->project, ScanStatus::Done, attributes: ['finished_at' => now()->subWeek()]);
        $this->findingOf($older, ['name' => 'old', 'ocd' => ['category' => 'marketing', 'platform' => 'Magnite', 'vendor' => 'Magnite, Inc.', 'description' => '', 'retention' => '', 'privacyPolicyUrl' => '']]);
        $last = $this->scanOf($this->project, ScanStatus::Done, attributes: ['finished_at' => now()]);
        $this->findingOf($last, ['name' => 'ttd', 'ai' => ['category' => 'marketing', 'vendor' => 'The UK Trade Desk Ltd.', 'description' => '']]);
        $this->findingOf($last, ['name' => '_gcl_au', 'ocd' => ['category' => 'marketing', 'platform' => 'Google Ads', 'vendor' => 'Google', 'description' => '', 'retention' => '', 'privacyPolicyUrl' => '']]);

        $this->assertSame([[21, true], [755, true]], array_map(fn (array $vendor): array => [$vendor['id'], $vendor['found']], $this->suggestions()));
    }

    #[Test]
    public function a_clients_person_who_sees_the_project_sees_them(): void
    {
        $this->actingAs($this->clientPerson($this->project->client));

        $this->assertSame([755], array_column($this->suggestions(), 'id'));
    }
}
