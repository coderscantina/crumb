<?php

declare(strict_types=1);

namespace Tests\Feature\Tcf;

use App\Actions\Projects\AddCatalogService;
use App\Enums\ClientRights;
use App\Enums\ServiceLoad;
use App\Models\Project;
use App\Models\Service;
use App\Models\TcfSetting;
use App\Mutations\Service\CreateService;
use App\Support\ServiceCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

/**
 * A service added from the catalogue keeps the entry's TCF vendor, and on
 * a TCF project the entry's load mode: AdSense and Ad Manager run governed
 * by TCF there, so a reject still gets limited ads (0023).
 */
#[CoversClass(CreateService::class)]
#[CoversClass(AddCatalogService::class)]
final class CatalogServiceTcfTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    private function project(bool $tcf): Project
    {
        $project = $this->projectFor(ClientRights::Edit);
        if ($tcf) {
            $setting = new TcfSetting(['project_id' => $project->id, 'enabled' => true, 'vendors' => [755], 'publisher_country_code' => 'AT']);
            $setting->team_id = $project->team_id;
            $setting->save();
        }

        return $project;
    }

    private function create(Project $project, string $catalogKey, ?string $key = null): Service
    {
        $entry = app(ServiceCatalog::class)->find($catalogKey);
        $this->assertNotNull($entry);
        $category = $project->categories()->where('key', $entry['category'])->value('id');

        $id = $this->mutate('services.create', [...$entry, 'projectId' => $project->id, 'categoryId' => $category, 'key' => $key ?? $entry['key'], 'catalogKey' => $catalogKey, 'description' => $entry['name']])
            ->assertOk()
            ->json('result.id');

        return Service::query()->findOrFail($id);
    }

    #[Test]
    public function an_ad_tag_from_the_catalogue_runs_governed_by_tcf_on_a_tcf_project_only(): void
    {
        $this->createAndActAs(role: 'member');

        foreach (['google-adsense', 'google-ad-manager'] as $catalogKey) {
            $tcf = $this->create($this->project(tcf: true), $catalogKey);
            $this->assertSame([755, ServiceLoad::Tcf], [$tcf->tcf_vendor, $tcf->load], $catalogKey);

            $plain = $this->create($this->project(tcf: false), $catalogKey);
            $this->assertSame([755, ServiceLoad::Category], [$plain->tcf_vendor, $plain->load], $catalogKey);
        }
    }

    #[Test]
    public function an_entry_without_tcf_fields_and_a_service_by_hand_wait_for_their_category(): void
    {
        $this->createAndActAs(role: 'member');
        $project = $this->project(tcf: true);

        $ga = $this->create($project, 'google-analytics');
        $this->assertSame([null, ServiceLoad::Category], [$ga->tcf_vendor, $ga->load]);

        // The catalogue's fields sent along by hand count for nothing without the catalogue key.
        $entry = app(ServiceCatalog::class)->find('google-adsense');
        $this->assertNotNull($entry);
        $category = $project->categories()->where('key', 'marketing')->value('id');
        $id = $this->mutate('services.create', [...$entry, 'projectId' => $project->id, 'categoryId' => $category, 'key' => 'ads', 'catalogKey' => null, 'description' => 'Ads.'])->assertOk()->json('result.id');
        $byHand = Service::query()->findOrFail($id);
        $this->assertSame([null, ServiceLoad::Category], [$byHand->tcf_vendor, $byHand->load]);
    }

    #[Test]
    public function a_managed_script_brings_its_service_with_the_catalogue_tcf_fields(): void
    {
        $this->createAndActAs(role: 'member');
        $project = $this->project(tcf: true);

        $this->mutate('managedScripts.create', ['projectId' => $project->id, 'template' => 'google-adsense', 'parameters' => ['publisherId' => 'ca-pub-1234567890123456']])->assertOk();

        $service = Service::query()->where('project_id', $project->id)->sole();
        $this->assertSame(['google-adsense', 755, ServiceLoad::Tcf], [$service->catalog_key, $service->tcf_vendor, $service->load]);
    }
}
