<?php

declare(strict_types=1);

namespace Tests\Feature\Scan;

use App\Enums\ClientRights;
use App\Enums\ScanStatus;
use App\Models\Scan;
use App\Models\ScanFinding;
use App\Models\ScanReportSubscription;
use App\Models\ScanSettings;
use App\Models\Team;
use App\Services\Ai\Testing\FakeAiDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Registry\Catalog;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\ScansProjects;
use Tests\TestCase;

/**
 * Decision 0003 for scanning: an owner of team A reaches nothing of team B
 * through any scan query, mutation or AI action, and changes nothing there.
 * Every `scans.` operation is listed, and a new one without a case here
 * fails the test.
 */
final class CrossTeamScansTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;
    use ScansProjects;

    #[Test]
    public function an_owner_of_another_team_reaches_nothing_and_changes_nothing(): void
    {
        $driver = FakeAiDriver::swap('{"findings": []}');
        $project = $this->projectFor(ClientRights::Edit, Team::factory()->create());
        $scan = $this->scanOf($project, ScanStatus::Done);
        $finding = $this->findingOf($scan, ['name' => 'chat_uid', 'before_consent' => true]);

        $owner = $this->createAndActAs(role: 'owner');

        $queries = [
            'scans.overview' => ['projectId' => $project->id],
            'scans.findings' => ['scanId' => $scan->id],
            'scans.reportSubscription' => ['projectId' => $project->id, 'userId' => null],
        ];
        $mutations = [
            'scans.request' => ['projectId' => $project->id],
            'scans.updateSettings' => ['projectId' => $project->id, 'startUrls' => [], 'weekly' => false],
            'scans.updateBasicAuth' => ['projectId' => $project->id, 'username' => 'taken', 'password' => 'taken'],
            'scans.suggest' => ['scanId' => $scan->id],
            'scans.shareReport' => ['scanId' => $scan->id],
            'scans.subscribeReport' => ['projectId' => $project->id, 'scope' => 'client'],
        ];
        $ai = ['scans.classify' => ['scanId' => $scan->id], 'scans.explain' => ['scanId' => $scan->id]];

        $catalog = app(Catalog::class);
        $ours = array_values(array_filter(
            [...array_keys($catalog->queries()), ...array_keys($catalog->mutations())],
            fn (string $name): bool => str_starts_with($name, 'scans.'),
        ));
        $this->assertEqualsCanonicalizing($ours, [...array_keys($queries), ...array_keys($mutations)], 'every operation has a cross-team case');

        foreach ($queries as $name => $args) {
            $args = array_map(fn (?string $value): string => $value ?? $owner->id, $args);
            $this->postJson('/rq/subscribe', ['query' => $name, 'args' => $args])->assertNotFound();
        }
        foreach ($mutations as $name => $args) {
            $this->mutate($name, $args)->assertNotFound();
        }
        foreach ($ai as $name => $args) {
            $this->postJson('/api/ai/stream', ['action' => $name, 'args' => $args])->assertNotFound();
        }

        $this->assertSame(1, Scan::query()->withoutTeamScope()->count());
        $this->assertSame(0, ScanSettings::query()->withoutTeamScope()->count());
        $this->assertSame(0, ScanReportSubscription::query()->withoutTeamScope()->count());
        $this->assertNull(ScanFinding::query()->withoutTeamScope()->find($finding->id)?->ai);
        $this->assertSame([], $driver->calls);
    }
}
