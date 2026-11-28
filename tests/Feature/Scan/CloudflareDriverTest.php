<?php

declare(strict_types=1);

namespace Tests\Feature\Scan;

use App\Actions\Scanning\CloudflareDriver;
use App\Enums\ClientRights;
use App\Enums\ScanDriver;
use App\Enums\ScanStatus;
use App\Jobs\RunCloudflareScan;
use App\Models\ScanFinding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\ScansProjects;
use Tests\TestCase;

/**
 * The Cloudflare driver against Cloudflare's documented /script contract,
 * faked here per request. tests/e2e/scan.ts runs it against a stand-in that
 * loads the fixture sites in a real browser.
 */
#[CoversClass(CloudflareDriver::class)]
#[CoversClass(RunCloudflareScan::class)]
final class CloudflareDriverTest extends TestCase
{
    use PublishesProjects;
    use RefreshDatabase;
    use ScansProjects;

    private const string API = 'https://api.cloudflare.test/client/v4/accounts/acc/browser-rendering';

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakePublishing();
        config([
            'scanner.driver' => 'cloudflare',
            'scanner.cloudflare' => ['account_id' => 'acc', 'api_token' => 'cf-token', 'base_url' => 'https://api.cloudflare.test/client/v4', 'concurrency' => 2],
        ]);
    }

    #[Test]
    public function the_job_runs_each_page_and_pass_in_reused_sessions_and_stores_the_result(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $project->update(['domains' => [self::SITE]]);
        $scan = $this->scanOf($project, driver: ScanDriver::Cloudflare);
        $sessions = 0;
        Http::fake([
            'https://'.self::SITE.'/*' => Http::response('', 404),
            self::API.'/devtools/browser/*' => Http::response(['success' => true, 'result' => null]),
            self::API.'/script*' => function (Request $request) use (&$sessions) {
                $input = json_decode((string) preg_replace('/^.*return scanPage\(browser, (\{.*\})\);\s*\}$/s', '$1', (string) $request['code']), true);
                $session = preg_match('#/script/([\w-]+)$#', $request->url(), $match) === 1 ? $match[1] : 'session-'.(++$sessions);

                return Http::response(['success' => true, 'result' => $this->pageScan(
                    $input['url'],
                    $input['pass'],
                    cookies: $input['pass'] === 'no-consent' ? ['chat_uid'] : ['chat_uid', '_ga'],
                )], 200, ['cf-browser-session-id' => $session]);
            },
        ]);

        RunCloudflareScan::dispatchSync($scan->id);

        $scan->refresh();
        $this->assertSame([ScanStatus::Done, 2, 1], [$scan->status, count($scan->result['pages'] ?? []), $scan->violations]);
        $this->assertSame('cloudflare', $scan->result['driver'] ?? null);
        $this->assertSame(2, ScanFinding::query()->withoutTeamScope()->where('scan_id', $scan->id)->count());

        $scripts = Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/script'));
        $this->assertCount(2, $scripts);
        foreach ($scripts as [$request]) {
            $this->assertSame('Bearer cf-token', $request->header('Authorization')[0] ?? null);
            $this->assertSame(['code', 'library', 'timeout'], array_keys($request->data()));
            $this->assertSame('playwright', $request['library']);
            $this->assertStringStartsWith('async ({ browser }) => {', (string) $request['code']);
            $this->assertStringContainsString('async function scanPage(browser', (string) $request['code']);
            $this->assertStringNotContainsString('export async', (string) $request['code']);
        }
        // Both lanes opened a session in the first round; both are closed.
        Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE' && str_ends_with($request->url(), '/devtools/browser/session-1'));
        Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE' && str_ends_with($request->url(), '/devtools/browser/session-2'));
    }

    #[Test]
    public function a_rate_limit_is_waited_out_and_a_failed_page_becomes_an_error(): void
    {
        config(['scanner.cloudflare.concurrency' => 1]);
        $project = $this->projectFor(ClientRights::ReadOnly);
        $project->update(['domains' => [self::SITE]]);
        $scan = $this->scanOf($project, ScanStatus::Running, ScanDriver::Cloudflare, ['pages' => ['https://'.self::SITE.'/']]);
        Http::fake([
            self::API.'/devtools/browser/*' => Http::response(['success' => true, 'result' => null]),
            self::API.'/script*' => Http::sequence()
                ->push(['success' => false, 'errors' => [['code' => 2001, 'message' => 'Rate limit exceeded']]], 429, ['Retry-After' => '0'])
                ->push(['success' => true, 'result' => $this->pageScan('https://'.self::SITE.'/', 'no-consent')], 200, ['cf-browser-session-id' => 's1'])
                ->push(['success' => false, 'errors' => [['code' => 2000, 'message' => "crumb is not running on this page, so there is nothing to accept\n    at scanPage"]]], 422),
        ]);

        $result = app(CloudflareDriver::class)->run($scan);

        $this->assertCount(1, $result['pages']);
        $this->assertSame([['url' => 'https://'.self::SITE.'/', 'pass' => 'accept-all', 'message' => 'crumb is not running on this page, so there is nothing to accept']], $result['errors']);
    }

    #[Test]
    public function without_an_account_the_scan_fails_with_a_reason(): void
    {
        config(['scanner.cloudflare.api_token' => null]);
        $project = $this->projectFor(ClientRights::ReadOnly);
        $project->update(['domains' => [self::SITE]]);
        $scan = $this->scanOf($project, driver: ScanDriver::Cloudflare);
        Http::fake(['*' => Http::response('', 404)]);

        rescue(fn () => RunCloudflareScan::dispatchSync($scan->id), report: false);

        $scan->refresh();
        $this->assertSame(ScanStatus::Failed, $scan->status);
        $this->assertStringContainsString('CLOUDFLARE_BROWSER_TOKEN', $scan->errors[0]['message'] ?? '');
    }
}
