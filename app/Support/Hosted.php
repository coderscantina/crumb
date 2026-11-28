<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\DpaAcceptance;
use Illuminate\Support\Facades\Cache;

/**
 * The one reader of config `crumb.hosted`: whether this install is hosted
 * crumb and the DPA its teams accept (decision 0013). Everything here
 * answers "nothing to accept" when hosted is off.
 */
final class Hosted
{
    public static function enabled(): bool
    {
        return (bool) config('crumb.hosted.enabled');
    }

    public static function dpaVersion(): string
    {
        return (string) config('crumb.hosted.dpa_version');
    }

    /** The DPA text for the current version, from resources/legal/dpa. */
    public static function dpaText(): string
    {
        $version = self::dpaVersion();
        $path = resource_path("legal/dpa/{$version}.md");

        abort_unless(preg_match('/^[a-z0-9][a-z0-9.-]*$/', $version) === 1 && is_file($path), 500, "No DPA text for version {$version}.");

        return (string) file_get_contents($path);
    }

    /**
     * Whether the team still has to accept the current DPA before it may use
     * the app. An acceptance never goes away, so a yes is cached for good.
     */
    public static function dpaRequired(?string $teamId): bool
    {
        if (! self::enabled() || $teamId === null) {
            return false;
        }

        $key = 'crumb:dpa:'.$teamId.':'.self::dpaVersion();

        if (Cache::get($key) === true) {
            return false;
        }

        $accepted = DpaAcceptance::query()->withoutTeamScope()
            ->where('team_id', $teamId)
            ->where('version', self::dpaVersion())
            ->exists();

        if ($accepted) {
            Cache::forever($key, true);
        }

        return ! $accepted;
    }
}
