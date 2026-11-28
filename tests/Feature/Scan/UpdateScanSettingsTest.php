<?php

declare(strict_types=1);

namespace Tests\Feature\Scan;

use App\Enums\ClientRights;
use App\Models\ScanSettings;
use App\Mutations\Scan\UpdateScanSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(UpdateScanSettings::class)]
final class UpdateScanSettingsTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    #[Test]
    public function start_urls_on_the_projects_domains_are_kept_and_weekly_scans_can_stop(): void
    {
        $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);
        $project->update(['domains' => ['shop.example']]);

        $this->mutate('scans.updateSettings', ['projectId' => $project->id, 'startUrls' => ['https://shop.example/', 'http://staging.shop.example:8080/cart'], 'weekly' => false])
            ->assertOk()
            ->assertJsonPath('result.weekly', false)
            ->assertJsonPath('result.startUrls', ['https://shop.example/', 'http://staging.shop.example:8080/cart']);

        $this->assertFalse(ScanSettings::query()->firstWhere('project_id', $project->id)?->weekly);
    }

    #[Test]
    public function a_start_url_on_someone_elses_site_is_refused(): void
    {
        $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);
        $project->update(['domains' => ['shop.example']]);

        $this->mutate('scans.updateSettings', ['projectId' => $project->id, 'startUrls' => ['https://shop.example.evil.test/'], 'weekly' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('startUrls.0');
        $this->mutate('scans.updateSettings', ['projectId' => $project->id, 'startUrls' => ['ftp://shop.example/'], 'weekly' => true])
            ->assertUnprocessable();

        $this->assertSame(0, ScanSettings::query()->count());
    }

    #[Test]
    public function a_read_only_client_or_another_client_changes_nothing(): void
    {
        $own = $this->projectFor(ClientRights::ReadOnly);
        $other = $this->projectFor(ClientRights::Edit);
        $this->actingAs($this->clientPerson($own->client));

        $this->mutate('scans.updateSettings', ['projectId' => $own->id, 'startUrls' => [], 'weekly' => false])->assertForbidden();
        $this->mutate('scans.updateSettings', ['projectId' => $other->id, 'startUrls' => [], 'weekly' => false])->assertForbidden();

        $this->assertSame(0, ScanSettings::query()->withoutTeamScope()->count());
    }
}
