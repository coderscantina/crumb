<?php

declare(strict_types=1);

namespace App\Actions\Tcf;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Server-side requests for the lists TCF depends on (the Global Vendor
 * List, IAB's CMP list, Google's ad tech providers), cached the way their
 * publishers ask: no new request before the Cache-Control max-age of the
 * last answer has run out. Browsers never load them.
 */
final readonly class CachedFetch
{
    /** Whether the last answer stored under `$key` has expired. */
    public function due(string $key): bool
    {
        return (int) Cache::get($key, 0) <= now()->getTimestamp();
    }

    public function get(string $url, bool $json = true): Response
    {
        return ($json ? Http::acceptJson() : Http::withHeaders([]))
            ->withOptions(['decode_content' => 'gzip, deflate'])
            ->timeout(30)
            ->get($url);
    }

    /** Keeps the answer fresh for its max-age, `$default` seconds when it sends none. */
    public function remember(string $key, Response $response, int $default): void
    {
        $maxAge = preg_match('/max-age=(\d+)/', $response->header('Cache-Control'), $match) === 1 ? (int) $match[1] : $default;
        Cache::put($key, now()->getTimestamp() + $maxAge);
    }
}
