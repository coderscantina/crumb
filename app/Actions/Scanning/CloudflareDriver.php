<?php

declare(strict_types=1);

namespace App\Actions\Scanning;

use App\Models\Scan;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Runs a claimed scan on Cloudflare Browser Run (decision 0008) and returns
 * its `$defs/ScanResult`. Each page and pass is one call to the documented
 * /script endpoint, which runs a Playwright function next to a browser and
 * returns its JSON: the function is packages/scanner/src/page-scan.js, the
 * one the worker runs, so both drivers record the same things the same way.
 *
 * `scanner.cloudflare.concurrency` lanes run at once, each in a browser
 * session of its own that later calls reuse and the last one closes, so a
 * scan opens a handful of sessions rather than one per page. Rate limits
 * (429) are waited out as `Retry-After` says.
 *
 * Built against developers.cloudflare.com/browser-run/script/ and tested
 * against a stand-in that follows it (packages/scanner/test/fake-cloudflare.ts),
 * never against Cloudflare itself.
 */
final readonly class CloudflareDriver
{
    private const int SCRIPT_TIMEOUT_MS = 120_000;

    private const int MAX_RETRIES = 3;

    /**
     * @return array{job: string, driver: string, startedAt: string, finishedAt: string, pages: array<int, array<string, mixed>>, errors: array<int, array{url: string|null, pass: string|null, message: string}>}
     */
    public function run(Scan $scan): array
    {
        $config = config('scanner.cloudflare');
        if (empty($config['account_id']) || empty($config['api_token'])) {
            throw new RuntimeException('CLOUDFLARE_ACCOUNT_ID and CLOUDFLARE_BROWSER_TOKEN are needed for the Cloudflare scanner driver.');
        }

        $base = "{$config['base_url']}/accounts/{$config['account_id']}/browser-rendering";
        $source = $this->source();
        $startedAt = now()->toIso8601ZuluString();
        $runs = [];
        $job = $scan->job();
        foreach ($job['passes'] as $pass) {
            foreach (array_slice($scan->pages, 0, (int) config('scanner.max_pages')) as $url) {
                $runs[] = ['url' => $url, 'pass' => $pass, ...(isset($job['basicAuth']) ? ['basicAuth' => $job['basicAuth']] : [])];
            }
        }

        $lanes = max(1, (int) $config['concurrency']);
        /** @var array<int, string|null> $sessions lane => session id */
        $sessions = array_fill(0, $lanes, null);
        $pages = [];
        $errors = [];

        try {
            foreach (array_chunk($runs, $lanes) as $round) {
                $responses = $this->send($round, $sessions, $base, $config['api_token'], $source);

                foreach ($round as $lane => $run) {
                    $response = $responses[$lane];
                    $sessions[$lane] = $response?->header('cf-browser-session-id') ?: $sessions[$lane];

                    if ($response?->successful() && $response->json('success') === true && is_array($response->json('result'))) {
                        $pages[] = $response->json('result');
                    } else {
                        $errors[] = ['url' => $run['url'], 'pass' => $run['pass'], 'message' => self::message($response)];
                    }
                }
            }
        } finally {
            foreach (array_filter($sessions) as $session) {
                rescue(fn () => Http::withToken($config['api_token'])->timeout(15)->delete("{$base}/devtools/browser/{$session}"), report: false);
            }
        }

        return [
            'job' => $scan->jobId(),
            'driver' => 'cloudflare',
            'startedAt' => $startedAt,
            'finishedAt' => now()->toIso8601ZuluString(),
            'pages' => $pages,
            'errors' => $errors,
        ];
    }

    /**
     * One round: a call per lane, at once, each retried after a 429.
     *
     * @param  array<int, array{url: string, pass: string, basicAuth?: array{username: string, password: string, domains: array<int, string>}}>  $round
     * @param  array<int, string|null>  $sessions
     * @return array<int, Response|null>
     */
    private function send(array $round, array $sessions, string $base, string $token, string $source): array
    {
        $pending = array_keys($round);
        $responses = [];

        for ($attempt = 0; $pending !== [] && $attempt <= self::MAX_RETRIES; $attempt++) {
            $results = Http::pool(fn (Pool $pool) => array_map(fn (int $lane) => $pool->as((string) $lane)
                ->withToken($token)
                ->acceptJson()
                ->connectTimeout(10)
                ->timeout((int) (self::SCRIPT_TIMEOUT_MS / 1000) + 30)
                ->post($sessions[$lane] === null ? "{$base}/script?keep_alive=60000" : "{$base}/script/{$sessions[$lane]}", [
                    'code' => $this->code($source, $round[$lane]),
                    'library' => 'playwright',
                    'timeout' => self::SCRIPT_TIMEOUT_MS,
                ]), $pending));

            $wait = 0;
            $retry = [];
            foreach ($pending as $lane) {
                $response = $results[(string) $lane] ?? null;
                $responses[$lane] = $response instanceof Response ? $response : null;
                if ($response instanceof Response && $response->status() === 429) {
                    $retry[] = $lane;
                    $wait = max($wait, min(60, (int) ($response->header('Retry-After') ?: 10)));
                }
            }

            $pending = $retry;
            if ($pending !== [] && $attempt < self::MAX_RETRIES) {
                sleep($wait);
            }
        }

        return $responses;
    }

    /**
     * The function /script runs: page-scan.js, then a call of it with this page and pass.
     *
     * @param  array{url: string, pass: string, basicAuth?: array{username: string, password: string, domains: array<int, string>}}  $run
     */
    private function code(string $source, array $run): string
    {
        $input = json_encode([...$run, 'settleMs' => (int) config('scanner.settle_ms')], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return "async ({ browser }) => {\n{$source}\nreturn scanPage(browser, {$input});\n}";
    }

    private function source(): string
    {
        $source = file_get_contents((string) config('scanner.page_script'));
        if ($source === false || ! str_contains($source, 'export async function scanPage(')) {
            throw new RuntimeException('The page scan script is missing: '.config('scanner.page_script'));
        }

        return str_replace('export async function scanPage(', 'async function scanPage(', $source);
    }

    private static function message(?Response $response): string
    {
        if ($response === null) {
            return 'Cloudflare did not answer.';
        }

        $message = $response->json('errors.0.message');

        return is_string($message) && $message !== ''
            ? mb_substr(strtok($message, "\n") ?: $message, 0, 500)
            : "Cloudflare answered {$response->status()}.";
    }
}
