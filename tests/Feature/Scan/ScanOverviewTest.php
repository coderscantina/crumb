<?php

declare(strict_types=1);

namespace Tests\Feature\Scan;

use App\Enums\ClientRights;
use App\Enums\ScanStatus;
use App\Queries\Scan\ScanOverview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Facades\Reactive;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\ScansProjects;
use Tests\TestCase;

#[CoversClass(ScanOverview::class)]
final class ScanOverviewTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;
    use ScansProjects;

    #[Test]
    public function it_lists_the_latest_scans_and_the_default_start_urls(): void
    {
        $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);
        $project->update(['domains' => ['shop.example', 'www.shop.example']]);
        $this->scanOf($project, ScanStatus::Done, attributes: ['violations' => 2, 'pages' => ['https://shop.example/']]);

        $this->postJson('/rq/subscribe', ['query' => 'scans.overview', 'args' => ['projectId' => $project->id]])
            ->assertOk()
            ->assertJsonPath('result.weekly', true)
            ->assertJsonPath('result.startUrls', [])
            ->assertJsonPath('result.defaultStartUrls', ['https://shop.example/', 'https://www.shop.example/'])
            ->assertJsonPath('result.scans.0.violations', 2)
            ->assertJsonPath('result.scans.0.pages', 1);
    }

    #[Test]
    public function a_new_scan_pushes_the_new_result(): void
    {
        $user = $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);
        Reactive::fake();
        $this->actingAsSubscriber($user, 'scans.overview', ['projectId' => $project->id]);

        $this->scanOf($project);

        Reactive::assertPushed('scans.overview', fn (mixed $result): bool => count($result['scans']) === 1);
    }

    #[Test]
    public function a_client_sees_its_own_projects_scans_only(): void
    {
        $own = $this->projectFor(ClientRights::ReadOnly);
        $other = $this->projectFor(ClientRights::ReadOnly);
        $this->actingAs($this->clientPerson($own->client));

        $this->postJson('/rq/subscribe', ['query' => 'scans.overview', 'args' => ['projectId' => $own->id]])->assertOk();
        $this->postJson('/rq/subscribe', ['query' => 'scans.overview', 'args' => ['projectId' => $other->id]])->assertForbidden();
    }
}
