<?php

declare(strict_types=1);

namespace App\Actions\Scanning;

use App\Exceptions\UnsafeUrlException;
use App\Models\Project;
use App\Models\ScanSettings;
use App\Services\Security\OutboundUrlGuard;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use SimpleXMLElement;

/**
 * The pages a scan visits: sitemap pages, then the start URLs, at most
 * `scanner.max_pages`, keeping room for every start URL. Sitemaps are the
 * ones each start URL's robots.txt names, or /sitemap.xml, plus one level of
 * sitemap index. Only pages on the project's domains count. Every request
 * goes through OutboundUrlGuard, pinned to the addresses it approved, with
 * redirects followed by hand so each hop is checked too. A test
 * environment's basic auth credentials go with a hop only when its host is
 * on the environment's domains (0026).
 *
 * @phpstan-type Auth array{username: string, password: string, domains: array<int, string>}|null
 */
final readonly class ResolvePages
{
    private const int MAX_REDIRECTS = 3;

    private const int MAX_SITEMAPS = 6;

    private const int MAX_BYTES = 5_242_880;

    public function __construct(private OutboundUrlGuard $guard) {}

    /**
     * @return array<int, string>
     */
    public function for(Project $project): array
    {
        $start = array_values(array_unique(ScanSettings::for($project)->startUrls($project)));
        $max = max(1, (int) config('scanner.max_pages'));
        $room = max(0, $max - count($start));

        $found = [];
        $origins = array_unique(array_filter(array_map(self::origin(...), $start)));
        $credentials = $project->isTest() ? ScanSettings::for($project)->basic_auth : null;
        $auth = $credentials === null ? null : [...$credentials, 'domains' => $project->domains];

        foreach ($origins as $origin) {
            foreach ($this->sitemapsOf($origin, $auth) as $sitemap) {
                foreach ($this->pagesIn($sitemap, $auth) as $page) {
                    if (count($found) >= $room) {
                        break 3;
                    }
                    if (self::onDomains($page, $project->domains) && ! in_array($page, $start, true)) {
                        $found[$page] = true;
                    }
                }
            }
        }

        return array_slice([...array_keys($found), ...$start], 0, $max);
    }

    /**
     * Sitemaps robots.txt names, or the conventional one.
     *
     * @param  Auth  $auth
     * @return array<int, string>
     */
    private function sitemapsOf(string $origin, ?array $auth): array
    {
        preg_match_all('/^\s*sitemap:\s*(\S+)/mi', (string) $this->fetch("{$origin}/robots.txt", $auth), $matches);
        $named = array_filter($matches[1], fn (string $url): bool => self::origin($url) === $origin);

        return array_slice($named !== [] ? array_values(array_unique($named)) : ["{$origin}/sitemap.xml"], 0, self::MAX_SITEMAPS);
    }

    /**
     * Page URLs of a sitemap, following one level of sitemap index.
     *
     * @param  Auth  $auth
     * @return iterable<int, string>
     */
    private function pagesIn(string $sitemap, ?array $auth, bool $index = true): iterable
    {
        $xml = self::parse($this->fetch($sitemap, $auth));

        if ($xml === null) {
            return;
        }

        if ($index) {
            $children = array_slice($xml->xpath("//*[local-name()='sitemap']/*[local-name()='loc']") ?: [], 0, self::MAX_SITEMAPS);
            foreach ($children as $child) {
                $url = trim((string) $child);
                if (self::origin($url) === self::origin($sitemap)) {
                    yield from $this->pagesIn($url, $auth, false);
                }
            }
        }

        foreach ($xml->xpath("//*[local-name()='url']/*[local-name()='loc']") ?: [] as $loc) {
            yield trim((string) $loc);
        }
    }

    private static function parse(?string $body): ?SimpleXMLElement
    {
        if ($body === null || ! str_contains($body, '<')) {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $xml === false ? null : $xml;
    }

    /**
     * @param  array<int, string>  $domains
     */
    private static function onDomains(string $url, array $domains): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return preg_match('#^https?://#i', $url) === 1
            && array_any($domains, fn (string $domain): bool => $host === $domain || str_ends_with($host, ".{$domain}"));
    }

    private static function origin(string $url): ?string
    {
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return strtolower($parts['scheme']).'://'.strtolower($parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    /**
     * @param  Auth  $auth
     */
    private function fetch(string $url, ?array $auth): ?string
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            try {
                $addresses = $this->guard->assertSafe($url);
                $response = Http::withOptions([
                    'allow_redirects' => false,
                    'curl' => [CURLOPT_RESOLVE => $this->guard->curlResolveFor($url, $addresses)],
                ])
                    ->connectTimeout(5)
                    ->timeout(15)
                    ->withUserAgent(config('app.name').' scanner')
                    ->when($auth !== null && self::onDomains($url, $auth['domains']), fn (PendingRequest $request) => $request->withBasicAuth((string) $auth['username'], (string) $auth['password']))
                    ->get($url);
            } catch (UnsafeUrlException|ConnectionException) {
                return null;
            }

            if ($response->redirect()) {
                $location = $response->header('Location');
                $url = str_starts_with($location, '/') ? self::origin($url).$location : $location;

                if (preg_match('#^https?://#i', $url) !== 1) {
                    return null;
                }

                continue;
            }

            return $response->successful() ? substr($response->body(), 0, self::MAX_BYTES) : null;
        }

        return null;
    }
}
