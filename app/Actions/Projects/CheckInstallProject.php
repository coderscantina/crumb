<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Exceptions\UnsafeUrlException;
use App\Models\InstallCheck;
use App\Models\Project;
use App\Services\Security\OutboundUrlGuard;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * The install check: fetches https://<domain>/ for each of the project's
 * domains and looks for a script tag loading p_<key>.js. Every request goes
 * through OutboundUrlGuard, pinned to the addresses it approved, and
 * redirects are followed by hand so each hop is checked too.
 */
final readonly class CheckInstallProject
{
    private const int MAX_REDIRECTS = 3;

    /** Enough for any home page's <head>; the rest is never read. */
    private const int MAX_BYTES = 1_048_576;

    public function __construct(private OutboundUrlGuard $guard) {}

    public function execute(Project $project): InstallCheck
    {
        $results = [];

        foreach (array_slice($project->domains, 0, 10) as $domain) {
            $html = $this->fetch("https://{$domain}/");

            $results[] = [
                'domain' => $domain,
                'status' => match (true) {
                    $html === null => InstallCheck::UNREACHABLE,
                    self::embeds($html, $project->key) => InstallCheck::FOUND,
                    default => InstallCheck::MISSING,
                },
            ];
        }

        return InstallCheck::query()->updateOrCreate(
            ['project_id' => $project->id],
            ['results' => $results, 'checked_at' => now()],
        );
    }

    /** Whether the page has a script tag whose src ends in p_<key>.js. */
    public static function embeds(string $html, string $key): bool
    {
        return preg_match('/<script\b[^>]*\bsrc\s*=\s*["\']?[^"\'>\s]*\/p_'.preg_quote($key, '/').'\.js(?:[?#][^"\'>\s]*)?["\']?/i', $html) === 1;
    }

    private function fetch(string $url): ?string
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            try {
                $addresses = $this->guard->assertSafe($url);
                $response = Http::withOptions([
                    'allow_redirects' => false,
                    'curl' => [CURLOPT_RESOLVE => $this->guard->curlResolveFor($url, $addresses)],
                ])
                    ->connectTimeout(5)
                    ->timeout(10)
                    ->withUserAgent(config('app.name').' install check')
                    ->get($url);
            } catch (UnsafeUrlException|ConnectionException) {
                return null;
            }

            if ($response->redirect()) {
                $url = $this->next($url, $response);

                if ($url === null) {
                    return null;
                }

                continue;
            }

            return $response->successful() ? substr($response->body(), 0, self::MAX_BYTES) : null;
        }

        return null;
    }

    private function next(string $from, Response $response): ?string
    {
        $location = $response->header('Location');

        if ($location === '') {
            return null;
        }

        if (str_starts_with($location, '/')) {
            $parts = parse_url($from);

            return ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '').$location;
        }

        return preg_match('#^https?://#i', $location) === 1 ? $location : null;
    }
}
