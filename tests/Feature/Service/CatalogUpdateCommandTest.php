<?php

declare(strict_types=1);

namespace Tests\Feature\Service;

use App\Console\Commands\CatalogUpdateCommand;
use App\Enums\ClientRights;
use App\Models\AuditEntry;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\FakesServiceCatalog;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(CatalogUpdateCommand::class)]
final class CatalogUpdateCommandTest extends TestCase
{
    use FakesServiceCatalog;
    use PublishesProjects;
    use RefreshDatabase;

    #[Test]
    public function it_updates_automatic_services_by_minor_and_patch_versions_only(): void
    {
        $this->fakeCatalog([
            $this->trackerEntry('1.1.0'),
            $this->trackerEntry('2.0.0', ['key' => 'pixel']),
        ]);
        $project = $this->projectFor(ClientRights::Edit);
        $service = fn (string $key, string $catalogKey, string $updates): Service => Service::factory()->create([
            'project_id' => $project->id, 'key' => $key, 'catalog_key' => $catalogKey, 'catalog_version' => '1.0.0', 'catalog_updates' => $updates,
        ]);
        $minor = $service('tracker', 'tracker', 'auto');
        $major = $service('pixel', 'pixel', 'auto');
        $manual = $service('tracker-2', 'tracker', 'manual');

        $this->artisan('catalog:update')->expectsOutputToContain('Updated 1 service.')->assertSuccessful();

        $this->assertSame('1.1.0', $minor->fresh()?->catalog_version);
        $this->assertSame('1.0.0', $major->fresh()?->catalog_version);
        $this->assertSame('1.0.0', $manual->fresh()?->catalog_version);

        // The history shows the system as the one who changed it.
        $entry = AuditEntry::query()->withoutTeamScope()->where('subject_id', $minor->id)->where('event', AuditEntry::UPDATED)->sole();
        $this->assertNull($entry->actor_id);
        $this->assertSame(['before' => '1.0.0', 'after' => '1.1.0'], $entry->changes['catalog_version']);
    }
}
