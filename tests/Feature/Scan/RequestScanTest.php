<?php

declare(strict_types=1);

namespace Tests\Feature\Scan;

use App\Actions\Scanning\QueueScan;
use App\Enums\ClientRights;
use App\Jobs\RunCloudflareScan;
use App\Models\Scan;
use App\Mutations\Scan\RequestScan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\ScansProjects;
use Tests\TestCase;

#[CoversClass(RequestScan::class)]
#[CoversClass(QueueScan::class)]
final class RequestScanTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;
    use ScansProjects;

    #[Test]
    public function it_queues_one_scan_for_the_worker_and_returns_it_again_while_open(): void
    {
        Queue::fake();
        $user = $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);

        $id = $this->mutate('scans.request', ['projectId' => $project->id])
            ->assertOk()
            ->assertJsonPath('result.status', 'queued')
            ->assertJsonPath('result.driver', 'playwright-worker')
            ->assertJsonPath('result.requestedBy', $user->name)
            ->json('result.id');
        $this->mutate('scans.request', ['projectId' => $project->id])->assertOk()->assertJsonPath('result.id', $id);

        $this->assertSame(1, Scan::query()->count());
        Queue::assertNothingPushed();
    }

    #[Test]
    public function with_the_cloudflare_driver_the_scan_starts_its_job(): void
    {
        Queue::fake();
        config(['scanner.driver' => 'cloudflare']);
        $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);

        $id = $this->mutate('scans.request', ['projectId' => $project->id])->assertOk()->json('result.id');

        Queue::assertPushed(RunCloudflareScan::class, fn (RunCloudflareScan $job): bool => $job->scanId === $id);
    }

    #[Test]
    public function a_client_that_may_edit_scans_its_own_project_and_a_read_only_one_does_not(): void
    {
        $editable = $this->projectFor(ClientRights::Edit);
        $this->actingAs($this->clientPerson($editable->client));
        $this->mutate('scans.request', ['projectId' => $editable->id])->assertOk();
        $this->mutate('scans.request', ['projectId' => $this->projectFor(ClientRights::Edit)->id])->assertForbidden();

        $readOnly = $this->projectFor(ClientRights::ReadOnly);
        $this->actingAs($this->clientPerson($readOnly->client));
        $this->mutate('scans.request', ['projectId' => $readOnly->id])->assertForbidden();

        $this->assertSame(1, Scan::query()->withoutTeamScope()->count());
    }
}
