<?php

declare(strict_types=1);

namespace Tests\Feature\Scan;

use App\Actions\Scanning\BuildScanReport;
use App\Actions\Scanning\ScanReportLink;
use App\Console\Commands\SendScanReportsCommand;
use App\Enums\ClientRights;
use App\Enums\ScanStatus;
use App\Models\Project;
use App\Models\Scan;
use App\Models\ScanReportSubscription;
use App\Models\User;
use App\Mutations\Scan\ShareReportScan;
use App\Mutations\Scan\SubscribeReportScan;
use App\Notifications\ScanReportNotification;
use App\Queries\Scan\ReportSubscriptionScan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\ScansProjects;
use Tests\TestCase;

#[CoversClass(ShareReportScan::class)]
#[CoversClass(ScanReportLink::class)]
#[CoversClass(BuildScanReport::class)]
#[CoversClass(SubscribeReportScan::class)]
#[CoversClass(ReportSubscriptionScan::class)]
#[CoversClass(SendScanReportsCommand::class)]
final class ScanReportTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;
    use ScansProjects;

    /** @return array{Project, Scan, Scan} the project, a clean scan, and the later one with a violation */
    private function scanned(): array
    {
        $project = $this->projectFor(ClientRights::Edit);
        $home = 'https://'.self::SITE.'/';
        $shop = 'https://'.self::SITE.'/shop';
        $before = $this->scanOf($project, ScanStatus::Done, attributes: ['finished_at' => now()->subWeek(), 'pages' => [$home], 'result' => $this->observing([$home])]);
        $this->findingOf($before, ['name' => '_ga']);
        $this->findingOf($before, ['name' => 'old_cookie']);
        $latest = $this->scanOf($project, ScanStatus::Done, attributes: ['finished_at' => now(), 'pages' => [$home, $shop], 'result' => $this->observing([$home, $shop])]);
        $this->findingOf($latest, ['name' => '_ga']);
        $this->findingOf($latest, ['name' => '_fbp', 'before_consent' => true]);

        return [$project, $before, $latest];
    }

    /**
     * A stored result that observed these pages in both passes.
     *
     * @param  array<int, string>  $pages
     * @param  array<int, string>  $failedAfterAccepting  pages the accept-all pass did not observe
     * @return array<string, mixed>
     */
    private function observing(array $pages, array $failedAfterAccepting = []): array
    {
        $loads = [];
        foreach (Scan::PASSES as $pass) {
            foreach ($pages as $url) {
                if ($pass === 'no-consent' || ! in_array($url, $failedAfterAccepting, true)) {
                    $loads[] = $this->pageScan($url, $pass);
                }
            }
        }

        return ['pages' => $loads, 'errors' => []];
    }

    private function share(Scan $scan): string
    {
        return $this->mutate('scans.shareReport', ['scanId' => $scan->id])->assertOk()->json('result.url');
    }

    /** The report's API call for a link, as the report page makes it. */
    private function api(string $link): string
    {
        return str_replace('/reports/scans/', '/api/scan-reports/', $link);
    }

    #[Test]
    public function a_shared_link_opens_that_one_report_without_signing_in(): void
    {
        $this->createAndActAs(role: 'member');
        [$project, $before, $latest] = $this->scanned();

        $link = $this->share($latest);
        $this->assertStringStartsWith(url("/reports/scans/{$latest->id}?expires="), $link);

        $this->app['auth']->forgetGuards();
        $this->getJson($this->api($link))->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex')
            ->assertJsonPath('data.projectName', $project->name)
            ->assertJsonPath('data.clientName', $project->client->name)
            ->assertJsonPath('data.pages', ['https://'.self::SITE.'/', 'https://'.self::SITE.'/shop'])
            ->assertJsonPath('data.violations', 1)
            ->assertJsonPath('data.findings.0.name', '_fbp')
            ->assertJsonPath('data.previousViolations', 0)
            ->assertJsonPath('data.appeared.0.name', '_fbp')
            ->assertJsonPath('data.gone.0.name', 'old_cookie')
            ->assertJsonPath('data.complete', true)
            ->assertJsonPath('data.coverage', [['pass' => 'no-consent', 'observed' => 2, 'total' => 2], ['pass' => 'accept-all', 'observed' => 2, 'total' => 2]])
            ->assertJsonMissingPath('data.requestedBy');

        // The signature names this scan and this expiry, nothing else.
        $this->getJson(str_replace($latest->id, $before->id, $this->api($link)))->assertForbidden();
        $this->getJson(preg_replace('/expires=\d+/', 'expires='.now()->addYear()->timestamp, $this->api($link)) ?? '')->assertForbidden();
        $this->getJson(preg_replace('/signature=[0-9a-f]+/', 'signature='.str_repeat('0', 64), $this->api($link)) ?? '')->assertForbidden();
        $this->getJson("/api/scan-reports/{$latest->id}")->assertForbidden();

        $this->travel(ScanReportLink::DAYS + 1)->days();
        $this->getJson($this->api($link))->assertForbidden();
    }

    #[Test]
    public function an_incomplete_scan_reports_its_coverage_and_compares_only_what_both_scans_observed(): void
    {
        $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::Edit);
        $home = 'https://'.self::SITE.'/';
        $shop = 'https://'.self::SITE.'/shop';
        $before = $this->scanOf($project, ScanStatus::Done, attributes: ['finished_at' => now()->subWeek(), 'pages' => [$home], 'result' => $this->observing([$home])]);
        $this->findingOf($before, ['name' => 'on_home']);
        // The shop page failed after accepting this time, so what was seen there says nothing about the shop.
        $latest = $this->scanOf($project, ScanStatus::Done, attributes: ['finished_at' => now(), 'pages' => [$home, $shop], 'result' => $this->observing([$home, $shop], failedAfterAccepting: [$shop])]);
        $this->findingOf($latest, ['name' => 'only_where_unseen_before', 'pages' => [$shop]]);
        $this->findingOf($before, ['name' => 'was_on_shop', 'pages' => [$shop]]);

        $link = $this->share($latest);
        $this->app['auth']->forgetGuards();
        $this->getJson($this->api($link))->assertOk()
            ->assertJsonPath('data.complete', false)
            ->assertJsonPath('data.coverage.1', ['pass' => 'accept-all', 'observed' => 1, 'total' => 2])
            ->assertJsonPath('data.violations', 0)
            ->assertJsonPath('data.appeared', [])
            ->assertJsonPath('data.gone', [['type' => 'cookie', 'name' => 'on_home', 'scope' => self::SITE, 'violation' => false]]);
    }

    #[Test]
    public function only_a_finished_scan_is_shared_and_only_by_who_may_change_the_project(): void
    {
        $this->createAndActAs(role: 'owner');
        [$project, , $latest] = $this->scanned();
        $queued = $this->scanOf($project);

        $this->mutate('scans.shareReport', ['scanId' => $queued->id])->assertUnprocessable();

        $this->actingAs($this->clientPerson($this->projectFor(ClientRights::Edit)->client));
        $this->mutate('scans.shareReport', ['scanId' => $latest->id])->assertForbidden();

        $readOnly = $this->projectFor(ClientRights::ReadOnly);
        $this->actingAs($this->clientPerson($readOnly->client));
        $this->mutate('scans.shareReport', ['scanId' => $this->scanOf($readOnly, ScanStatus::Done)->id])->assertForbidden();
    }

    #[Test]
    public function a_person_picks_no_report_this_projects_or_the_whole_clients(): void
    {
        $user = $this->createAndActAs(role: 'member');
        [$project] = $this->scanned();
        $subscription = fn () => $this->postJson('/rq/subscribe', ['query' => 'scans.reportSubscription', 'args' => ['projectId' => $project->id, 'userId' => $user->id]]);

        $subscription()->assertOk()->assertJsonPath('result.scope', 'none')->assertJsonPath('result.clientName', $project->client->name);

        $this->mutate('scans.subscribeReport', ['projectId' => $project->id, 'scope' => 'project'])->assertOk();
        $subscription()->assertJsonPath('result.scope', 'project');
        $this->mutate('scans.subscribeReport', ['projectId' => $project->id, 'scope' => 'client'])->assertOk();
        $subscription()->assertJsonPath('result.scope', 'client');
        $this->assertSame(1, ScanReportSubscription::query()->count());
        $this->mutate('scans.subscribeReport', ['projectId' => $project->id, 'scope' => 'none'])->assertOk();
        $subscription()->assertJsonPath('result.scope', 'none');
        $this->assertSame(0, ScanReportSubscription::query()->count());

        // Only about oneself, and only on a project one sees.
        $this->postJson('/rq/subscribe', ['query' => 'scans.reportSubscription', 'args' => ['projectId' => $project->id, 'userId' => User::factory()->create()->id]])->assertForbidden();
        $this->actingAs($person = $this->clientPerson($this->projectFor(ClientRights::Edit)->client));
        $this->mutate('scans.subscribeReport', ['projectId' => $project->id, 'scope' => 'project'])->assertForbidden();
        $this->postJson('/rq/subscribe', ['query' => 'scans.reportSubscription', 'args' => ['projectId' => $project->id, 'userId' => $person->id]])->assertForbidden();
    }

    #[Test]
    public function the_weekly_email_lists_every_followed_project_it_may_see_clean_ones_included(): void
    {
        Notification::fake();
        $owner = $this->createAndActAs(role: 'owner');
        [$shop, , $latest] = $this->scanned();
        $blog = Project::factory()->create(['team_id' => $shop->team_id, 'client_id' => $shop->client_id, 'name' => 'Blog']);
        $clean = $this->scanOf($blog, ScanStatus::Done, attributes: ['finished_at' => now()]);
        $this->findingOf($clean, ['name' => '_ga']);
        $other = $this->projectFor(ClientRights::Edit);
        $this->mutate('scans.subscribeReport', ['projectId' => $shop->id, 'scope' => 'client'])->assertOk();
        $this->mutate('scans.subscribeReport', ['projectId' => $other->id, 'scope' => 'project'])->assertOk();

        // A client's person who followed another client's project before losing sight of it.
        $person = $this->clientPerson($other->client);
        $stale = new ScanReportSubscription(['user_id' => $person->id, 'project_id' => $shop->id]);
        $stale->team_id = $shop->team_id;
        $stale->save();

        $this->artisan('scans:reports')->assertSuccessful();

        Notification::assertSentTo($owner, ScanReportNotification::class, function (ScanReportNotification $notification) use ($owner, $latest, $other): bool {
            $projects = array_column($notification->toArray($owner)['projects'], 'project');
            $mail = implode("\n", $notification->toMail($owner)->introLines);
            sort($projects);
            $expected = ['Blog', $latest->project->name, $other->name];
            sort($expected);

            return $projects === $expected
                && str_contains($mail, 'Blog: nothing set before consent.')
                && str_contains($mail, '1 thing set before consent.')
                && str_contains($mail, 'not scanned yet.')
                && str_contains($mail, "/reports/scans/{$latest->id}?expires=");
        });
        Notification::assertNotSentTo($person, ScanReportNotification::class);
    }
}
