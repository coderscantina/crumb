<?php

declare(strict_types=1);

namespace Tests\Feature\Scan;

use App\Console\Commands\ScheduleScansCommand;
use App\Enums\ClientRights;
use App\Enums\ScanDriver;
use App\Enums\ScanStatus;
use App\Models\Project;
use App\Models\Publication;
use App\Models\Scan;
use App\Models\ScanSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\ScansProjects;
use Tests\TestCase;

#[CoversClass(ScheduleScansCommand::class)]
final class ScheduleScansCommandTest extends TestCase
{
    use PublishesProjects;
    use RefreshDatabase;
    use ScansProjects;

    #[Test]
    public function published_projects_are_scanned_once_a_week_unless_they_opted_out(): void
    {
        $this->travelTo('2026-11-02 09:00');
        $due = $this->published();
        $optedOut = $this->published();
        $settings = new ScanSettings(['project_id' => $optedOut->id, 'start_urls' => [], 'weekly' => false]);
        $settings->team_id = $optedOut->team_id;
        $settings->save();
        $unpublished = $this->projectFor(ClientRights::ReadOnly);
        $unpublished->update(['domains' => ['shop.example']]);
        $recent = $this->published();
        $this->scanOf($recent, ScanStatus::Done);

        $this->artisan('scans:schedule')->assertSuccessful();
        $this->assertSame([$due->id], Scan::query()->withoutTeamScope()->where('trigger', Scan::SCHEDULE)->pluck('project_id')->all());

        // Six days on, nothing is due; eight days on, both scanned projects are.
        $this->travel(6)->days();
        $this->artisan('scans:schedule')->assertSuccessful();
        $this->assertSame(1, Scan::query()->withoutTeamScope()->where('trigger', Scan::SCHEDULE)->count());
        Scan::query()->withoutTeamScope()->update(['status' => ScanStatus::Done]);
        $this->travel(2)->days();
        $this->artisan('scans:schedule')->assertSuccessful();
        $this->assertEqualsCanonicalizing([$due->id, $due->id, $recent->id], Scan::query()->withoutTeamScope()->where('trigger', Scan::SCHEDULE)->pluck('project_id')->all());
    }

    #[Test]
    public function a_cloudflare_scan_that_stopped_fails_and_a_worker_scan_waits_to_be_claimed_again(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $stopped = $this->scanOf($project, ScanStatus::Running, ScanDriver::Cloudflare, ['claimed_at' => now()->subHours(2)]);
        $worker = $this->scanOf($this->projectFor(ClientRights::ReadOnly), ScanStatus::Running, ScanDriver::Worker, ['claimed_at' => now()->subHours(2)]);

        $this->artisan('scans:schedule')->assertSuccessful();

        $this->assertSame(ScanStatus::Failed, $stopped->fresh()?->status);
        $this->assertSame(ScanStatus::Running, $worker->fresh()?->status);
    }

    private function published(): Project
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $project->update(['domains' => ['shop.example']]);
        $publication = new Publication(['project_id' => $project->id, 'status' => 'published', 'config' => (object) [], 'locales' => (object) [], 'scope' => []]);
        $publication->team_id = $project->team_id;
        $publication->config_version = 1;
        $publication->save();

        return $project;
    }
}
