<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Project;

/**
 * Shared consent across a project's domains (decision 0016): the parent
 * domain the consent cookie is stored on, and the domains links hand the
 * choice to. Compiles to `$defs/Sharing` in the published config.
 */
final class Sharing
{
    /**
     * Whether a cookie domain may be used for these site domains: one of them
     * is the domain or below it, and it is not a public suffix, which
     * browsers refuse cookies on.
     *
     * @param  array<int, string>  $domains
     */
    public static function coversADomain(string $cookieDomain, array $domains): bool
    {
        $covers = array_filter($domains, fn (string $domain): bool => $domain === $cookieDomain || str_ends_with($domain, ".{$cookieDomain}"));

        return $covers !== [] && ! PublicSuffixes::contains($cookieDomain);
    }

    /**
     * The config's `sharing`, or null when the project shares nothing. Link
     * handoff needs a second domain to hand to.
     *
     * @return array{cookieDomain?: string, handoff?: array<int, string>}|null
     */
    public static function config(Project $project): ?array
    {
        $domains = array_values($project->domains);
        $sharing = array_filter([
            'cookieDomain' => $project->cookie_domain,
            'handoff' => $project->link_handoff && count($domains) > 1 ? $domains : [],
        ]);

        return $sharing === [] ? null : $sharing;
    }
}
