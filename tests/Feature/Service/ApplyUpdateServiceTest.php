<?php

declare(strict_types=1);

namespace Tests\Feature\Service;

use App\Actions\Projects\UpdateCatalogService;
use App\Enums\ClientRights;
use App\Models\Project;
use App\Models\Service;
use App\Mutations\Service\ApplyUpdateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\FakesServiceCatalog;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(ApplyUpdateService::class)]
#[CoversClass(UpdateCatalogService::class)]
final class ApplyUpdateServiceTest extends TestCase
{
    use FakesServiceCatalog;
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    private function tracker(Project $project): Service
    {
        return Service::factory()->create([
            'project_id' => $project->id,
            'key' => 'tracker',
            'catalog_key' => 'tracker',
            'catalog_version' => '1.0.0',
            'name' => 'Old tracker',
            'hosts' => ['cdn.tracker.example', 'own.example'],
            'cookies' => [['name' => '_t', 'retentionDays' => 365], ['name' => 'mine', 'retentionDays' => 1]],
            'storage' => [],
            'consent_mode' => [],
        ]);
    }

    #[Test]
    public function an_update_takes_the_entry_and_keeps_what_was_added_by_hand(): void
    {
        $this->createAndActAs(role: 'member');
        $this->fakeCatalog([$this->trackerEntry('2.0.0')]);
        $project = $this->projectFor(ClientRights::Edit);
        $service = $this->tracker($project);

        $this->mutate('services.applyUpdate', ['id' => $service->id])
            ->assertOk()
            ->assertJsonPath('result.catalogVersion', '2.0.0')
            ->assertJsonPath('result.catalogUpdate', null);

        $service->refresh();
        $this->assertSame('Tracker', $service->name);
        $this->assertSame(['cdn.tracker.example', 'own.example', 'api.tracker.example'], $service->hosts);
        // The entry's retention wins for a cookie both list.
        $this->assertSame([['name' => '_t', 'retentionDays' => 30], ['name' => 'mine', 'retentionDays' => 1], ['name' => '_t_id', 'retentionDays' => 7]], $service->cookies);
        // assertEquals: MySQL's JSON type keeps no key order.
        $this->assertEquals([['type' => 'local', 'key' => 'tracker']], $service->storage);
        $this->assertSame(['analytics_storage'], $service->consent_mode);
        // A major version moves it to the entry's category.
        $this->assertSame('marketing', $service->category->key);
    }

    #[Test]
    public function a_client_without_the_edit_right_cannot_apply_an_update(): void
    {
        $this->createAndActAs(role: 'member');
        $this->fakeCatalog([$this->trackerEntry('1.1.0')]);
        $readOnly = $this->tracker($this->projectFor(ClientRights::ReadOnly));

        $this->actingAs($this->clientPerson($readOnly->project->client));
        $this->mutate('services.applyUpdate', ['id' => $readOnly->id])->assertForbidden();
        $this->assertSame('1.0.0', $readOnly->fresh()?->catalog_version);
    }
}
