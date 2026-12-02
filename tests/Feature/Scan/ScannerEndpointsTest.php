<?php

declare(strict_types=1);

namespace Tests\Feature\Scan;

use App\Actions\Scanning\ClaimScan;
use App\Enums\ClientRights;
use App\Enums\ScanDriver;
use App\Enums\ScanStatus;
use App\Http\Controllers\Scanner\ScanJobController;
use App\Http\Controllers\Scanner\ScanResultController;
use App\Models\Scan;
use App\Models\ScanFinding;
use App\Notifications\ScanViolationsNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\ScansProjects;
use Tests\TestCase;

/**
 * The worker's side of the scanner protocol: GET /api/scanner/jobs claims a
 * job for an installation token, POST /api/scanner/results takes only a
 * result signed with that installation's secret for a job it claimed.
 */
#[CoversClass(ScanJobController::class)]
#[CoversClass(ScanResultController::class)]
final class ScannerEndpointsTest extends TestCase
{
    use PublishesProjects;
    use RefreshDatabase;
    use ScansProjects;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakePublishing();
        // No sitemap anywhere: the start URLs are the pages.
        Http::fake(['*' => Http::response('', 404)]);
    }

    #[Test]
    public function a_worker_claims_the_oldest_job_once_and_gets_a_valid_scan_job(): void
    {
        [, $token] = $this->installation();
        $project = $this->projectFor(ClientRights::ReadOnly);
        $project->update(['domains' => [self::SITE]]);
        $first = $this->scanOf($project);
        $this->scanOf($this->projectFor(ClientRights::ReadOnly), driver: ScanDriver::Cloudflare);

        $job = $this->withToken($token)->getJson('/api/scanner/jobs')->assertOk();

        $this->assertSame([], $this->schemaErrors('ScanJob', (string) $job->getContent()));
        $job->assertJson([
            'job' => $first->jobId(),
            'project' => $project->key,
            'configUrl' => self::PUBLISH_URL."/p_{$project->key}.js",
            'pages' => ['https://'.self::SITE.'/'],
            'maxPages' => 50,
            'passes' => ['no-consent', 'accept-all'],
        ]);
        $this->assertSame(ScanStatus::Running, $first->fresh()?->status);
        // The Cloudflare scan belongs to the app's own job, not to a worker.
        $this->withToken($token)->getJson('/api/scanner/jobs')->assertNoContent();
    }

    #[Test]
    public function a_claim_that_timed_out_is_handed_out_again(): void
    {
        [, $token] = $this->installation();
        $project = $this->projectFor(ClientRights::ReadOnly);
        $project->update(['domains' => [self::SITE]]);
        $scan = $this->scanOf($project, ScanStatus::Running, attributes: ['claimed_at' => now()->subMinutes(61)]);

        $this->withToken($token)->getJson('/api/scanner/jobs')->assertOk()->assertJsonPath('job', $scan->jobId());
    }

    #[Test]
    public function a_scan_whose_claim_timed_out_twice_fails_instead_of_going_out_again(): void
    {
        [, $token] = $this->installation();
        $project = $this->projectFor(ClientRights::ReadOnly);
        $project->update(['domains' => [self::SITE]]);
        $scan = $this->scanOf($project, ScanStatus::Running, attributes: ['claimed_at' => now()->subMinutes(61)]);

        $this->withToken($token)->getJson('/api/scanner/jobs')->assertOk();
        $this->assertSame([ClaimScan::TIMED_OUT], array_column((array) $scan->fresh()?->errors, 'message'));

        $this->travel(61)->minutes();
        $this->withToken($token)->getJson('/api/scanner/jobs')->assertNoContent();

        $failed = $scan->fresh();
        $this->assertSame(ScanStatus::Failed, $failed?->status);
        $this->assertSame([ClaimScan::TIMED_OUT, ClaimScan::TIMED_OUT], array_column($failed->errors, 'message'));
    }

    #[Test]
    public function an_unknown_token_gets_nothing(): void
    {
        $this->scanOf($this->projectFor(ClientRights::ReadOnly));

        $this->withToken('crumbscan_wrong')->getJson('/api/scanner/jobs')->assertUnauthorized();
        $this->getJson('/api/scanner/jobs')->assertUnauthorized();
        $this->assertSame(ScanStatus::Queued, Scan::query()->withoutTeamScope()->value('status'));
    }

    #[Test]
    public function a_signed_result_is_stored_and_its_violations_alert_the_agency(): void
    {
        Notification::fake();
        $owner = $this->createAndActAs(role: 'owner');
        [$installation, $token] = $this->installation();
        $project = $this->projectFor(ClientRights::ReadOnly);
        $clientPerson = $this->clientPerson($project->client);
        $this->serviceOn($project, 'necessary', ['cookies' => [['name' => 'sid', 'retentionDays' => null]], 'hosts' => []]);
        $this->serviceOn($project, 'analytics', ['cookies' => [['name' => '_ga*', 'retentionDays' => 730]], 'hosts' => ['tags.example']]);
        $page = 'https://'.self::SITE.'/';
        $scan = $this->scanOf($project, ScanStatus::Running, attributes: ['pages' => [$page], 'installation_id' => $installation->id, 'claimed_at' => now()]);

        $body = json_encode($this->resultFor($scan, [
            $this->pageScan($page, 'no-consent', cookies: ['sid', 'crumb', 'crumb-abc123def456', 'chat_uid'], storage: ['crumb', 'crumb-abc123def456', 'chat:visitor'], hosts: ['widget.example', 'cdn.crumb.test']),
            $this->pageScan($page, 'accept-all', cookies: ['sid', '_ga', '_ga_X1', 'crumb-tcf'], storage: ['crumb-tcf'], hosts: ['tags.example']),
        ]), JSON_THROW_ON_ERROR);

        $this->postResult($token, $installation->secret, $body)->assertNoContent();

        $scan->refresh();
        $this->assertSame([ScanStatus::Done, 3], [$scan->status, $scan->violations]);
        $findings = ScanFinding::query()->withoutTeamScope()->where('scan_id', $scan->id)->get()->keyBy('name');
        // crumb's own state, a test environment's included, and its own hosts are never findings.
        $this->assertEqualsCanonicalizing(['sid', 'chat_uid', '_ga', '_ga_X1', 'chat:visitor', 'widget.example', 'tags.example'], $findings->keys()->all());
        $this->assertTrue($findings['chat_uid']->before_consent);
        $this->assertFalse($findings['_ga']->before_consent);
        $this->assertSame('Google Analytics', $findings['_ga']->ocd['platform'] ?? null);
        Notification::assertSentTo($owner, ScanViolationsNotification::class);
        Notification::assertNotSentTo($clientPerson, ScanViolationsNotification::class);
    }

    #[Test]
    public function a_tampered_result_is_rejected_and_nothing_is_stored(): void
    {
        [$installation, $token] = $this->installation();
        $project = $this->projectFor(ClientRights::ReadOnly);
        $page = 'https://'.self::SITE.'/';
        $scan = $this->scanOf($project, ScanStatus::Running, attributes: ['pages' => [$page], 'installation_id' => $installation->id, 'claimed_at' => now()]);
        $body = json_encode($this->resultFor($scan, [$this->pageScan($page, 'no-consent', cookies: ['chat_uid'])]), JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $body, $installation->secret);
        $tampered = str_replace('chat_uid', 'harmless', $body);

        $this->call('POST', '/api/scanner/results', server: [
            'HTTP_AUTHORIZATION' => "Bearer {$token}",
            'HTTP_X_CRUMB_SIGNATURE' => $signature,
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], content: $tampered)->assertUnauthorized();
        $this->postResult($token, 'not-the-secret', $body)->assertUnauthorized();

        $this->assertSame(ScanStatus::Running, $scan->fresh()?->status);
        $this->assertSame(0, ScanFinding::query()->withoutTeamScope()->count());
    }

    #[Test]
    public function a_result_is_taken_once_and_only_from_the_installation_that_claimed_the_job(): void
    {
        [$claimer, $claimerToken] = $this->installation('claimer');
        [$other, $otherToken] = $this->installation('other');
        $page = 'https://'.self::SITE.'/';
        $scan = $this->scanOf($this->projectFor(ClientRights::ReadOnly), ScanStatus::Running, attributes: ['pages' => [$page], 'installation_id' => $claimer->id, 'claimed_at' => now()]);
        $body = json_encode($this->resultFor($scan, [$this->pageScan($page, 'no-consent')]), JSON_THROW_ON_ERROR);

        $this->postResult($otherToken, $other->secret, $body)->assertNotFound();
        $this->postResult($claimerToken, $claimer->secret, $body)->assertNoContent();
        $this->postResult($claimerToken, $claimer->secret, $body)->assertConflict();
    }

    #[Test]
    public function a_result_with_a_cookie_value_or_a_page_outside_the_job_is_refused_and_fails_its_scan(): void
    {
        [$installation, $token] = $this->installation();
        $page = 'https://'.self::SITE.'/';
        $project = $this->projectFor(ClientRights::ReadOnly);
        $scan = $this->scanOf($project, ScanStatus::Running, attributes: ['pages' => [$page], 'installation_id' => $installation->id, 'claimed_at' => now()]);

        $withValue = $this->pageScan($page, 'no-consent', cookies: ['sid']);
        $withValue['cookies'][0]['value'] = 'secret-session-id';
        $this->postResult($token, $installation->secret, (string) json_encode($this->resultFor($scan, [$withValue])))
            ->assertUnprocessable()->assertJsonValidationErrors('pages.0.cookies.0');

        $failed = $scan->fresh();
        $this->assertSame(ScanStatus::Failed, $failed?->status);
        $this->assertNull($failed->result);
        $this->assertStringStartsWith("The scanner's result was refused: ", $failed->errors[0]['message']);
        $this->assertStringNotContainsString('secret-session-id', (string) json_encode($failed->errors));
        $this->postResult($token, $installation->secret, (string) json_encode($this->resultFor($scan, [$this->pageScan($page, 'no-consent')])))->assertConflict();

        $other = $this->scanOf($project, ScanStatus::Running, attributes: ['pages' => [$page], 'installation_id' => $installation->id, 'claimed_at' => now()]);
        $elsewhere = $this->pageScan('https://elsewhere.example/', 'no-consent');
        $this->postResult($token, $installation->secret, (string) json_encode($this->resultFor($other, [$elsewhere])))
            ->assertUnprocessable()->assertJsonValidationErrors('pages.0.url');
        $this->assertSame(ScanStatus::Failed, $other->fresh()?->status);
    }
}
