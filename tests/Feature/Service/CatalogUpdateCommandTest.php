<?php

declare(strict_types=1);

namespace Tests\Feature\Service;

use App\Actions\Publishing\Publish;
use App\Actions\Publishing\PublishCatalogPatches;
use App\Actions\Publishing\WritePublication;
use App\Console\Commands\CatalogUpdateCommand;
use App\Enums\ClientRights;
use App\Enums\SystemPublication;
use App\Models\AuditEntry;
use App\Models\Project;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\FakesServiceCatalog;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(CatalogUpdateCommand::class)]
#[CoversClass(PublishCatalogPatches::class)]
final class CatalogUpdateCommandTest extends TestCase
{
    use FakesServiceCatalog;
    use InteractsWithReactive;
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
        // assertEquals: MySQL's JSON type keeps no key order.
        $this->assertEquals(['before' => '1.0.0', 'after' => '1.1.0'], $entry->changes['catalog_version']);
    }

    #[Test]
    public function a_patch_publishes_by_itself_without_approval_and_says_so_in_the_history(): void
    {
        $project = $this->published();
        $first = $project->livePublication()->value('id');

        $this->artisan('catalog:update')->expectsOutputToContain('Published 1 project.')->assertSuccessful();

        $live = $project->livePublication()->firstOrFail();
        $this->assertNotSame($first, $live->id);
        $this->assertSame([2, 1, SystemPublication::CatalogPatch, null], [$live->config_version, $live->scope_version, $live->system, $live->requested_by]);
        $this->assertSame('/* runtime of version 1 */', WritePublication::runtimeOf($project, 2), 'the live runtime stays');
        // It corrects the cookie and brings back nothing that was removed by hand.
        $service = $live->config->services[0];
        $this->assertSame([['tags.vendor.example'], '_t', 30, 1], [$service->hosts, $service->cookies[0]->name, $service->cookies[0]->retentionDays, count($service->cookies)]);

        $history = $this->postJson('/rq/subscribe', ['query' => 'projects.publications', 'args' => ['projectId' => $project->id]])->assertOk()->json('result');
        $this->assertSame([['catalog-patch', ['Tracker' => '1.0.1']], [null, []]], array_map(fn (array $row): array => [$row['system'], $row['updates']], $history));

        $this->artisan('catalog:update')->expectsOutputToContain('Updated 0 services.')->assertSuccessful();
        $this->assertSame(2, $project->livePublication()->value('config_version'));
    }

    #[Test]
    public function a_patch_waits_in_the_draft_behind_other_edits_and_open_requests(): void
    {
        $edited = $this->published();
        $edited->update(['imprint_url' => 'https://example.com/new-imprint']);
        $requested = $this->published();
        // A request stays open after its edit is taken back, so the draft is the live version again.
        $requested->update(['imprint_url' => 'https://example.com/new-imprint']);
        $this->mutate('projects.publish', ['id' => $requested->id])->assertJsonPath('result.status', 'pending');
        $requested->update(['imprint_url' => null]);

        $this->artisan('catalog:update')->expectsOutputToContain('Updated 2 services.')->assertSuccessful();

        foreach ([$edited, $requested] as $project) {
            $this->assertSame('1.0.1', $project->services()->value('catalog_version'));
            $this->assertSame(1, $project->livePublication()->value('config_version'));
        }
    }

    #[Test]
    public function a_minor_version_next_to_a_patch_stays_in_the_draft(): void
    {
        $project = $this->published(withMinor: true);

        $this->artisan('catalog:update')->expectsOutputToContain('Updated 2 services.')->assertSuccessful();

        // assertEquals: MySQL's JSON type keeps no key order.
        $this->assertEquals(['tracker' => '1.0.1', 'widget' => '1.0.0'], $project->livePublication()->firstOrFail()->catalog);
        $this->assertSame('1.1.0', $project->services()->where('key', 'widget')->value('catalog_version'));
    }

    /** A live project whose client approves publishes, with a patch due for its service. */
    private function published(bool $withMinor = false): Project
    {
        $disk = $this->fakePublishing();
        $this->fakeCatalog([$this->trackerEntry('1.0.1'), $this->trackerEntry('1.1.0', ['key' => 'widget'])]);
        $admin = $this->createAndActAs(role: 'admin');
        $project = $this->projectFor(ClientRights::Approve);
        foreach ($withMinor ? ['tracker', 'widget'] : ['tracker'] as $key) {
            Service::factory()->create([
                'project_id' => $project->id, 'key' => $key, 'catalog_key' => $key, 'catalog_version' => '1.0.0', 'name' => 'Old name',
                'cookies' => [['name' => '_t', 'retentionDays' => 365]],
            ]);
        }
        $publish = app(Publish::class);
        $publish->approve($publish->request($project->refresh(), $admin), $admin);
        $file = "p_{$project->key}.v1.js";
        $disk->put($file, WritePublication::projectSource($project->livePublication()->firstOrFail()->config, '/* runtime of version 1 */'));

        return $project;
    }
}
