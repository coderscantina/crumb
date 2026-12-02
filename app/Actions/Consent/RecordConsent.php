<?php

declare(strict_types=1);

namespace App\Actions\Consent;

use App\Enums\BeaconResult;
use App\Enums\PublicationStatus;
use App\Models\Category;
use App\Support\IpNetwork;
use App\Support\UserAgent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

/**
 * Turns one consent beacon into a consent record (consent model, consent
 * beacon). The body must be a `$defs/Beacon`, for a published config version
 * of an existing project, with choices only for that version's categories,
 * and services accepted on their own only where their category was not (0028).
 * A test environment's records are marked `test` (0026).
 * The record keeps the visitor's network and browser family, never the
 * address or the user agent.
 *
 * The beacon path runs on every visitor choice of every client site, so it
 * stays lean: one cache write, two queries and one insert, written past
 * Eloquent so no model event or reactive invalidation rides along.
 *
 * Two limits (decision 0016). Per visitor network and project, counted in
 * the cache for a minute before anything else touches the database, so
 * one network cannot use up a project's limit. Per project, counted from the
 * project's own records of the last minute.
 */
final readonly class RecordConsent
{
    /** The largest body accepted. A beacon with a long TC string is about 1 KB. */
    public const int MAX_BYTES = 16_384;

    public function execute(string $body, ?string $ip, ?string $userAgent): BeaconResult
    {
        $beacon = strlen($body) <= self::MAX_BYTES ? json_decode($body, false, 8) : null;

        if (! $beacon instanceof stdClass || ! self::isBeacon($beacon)) {
            return BeaconResult::Invalid;
        }

        $network = IpNetwork::of($ip);

        if ($network !== null && self::networkHits($beacon->project, $network) > (int) config('crumb.consent.network_rate_limit')) {
            return BeaconResult::Limited;
        }

        /** @var object{id: string, team_id: string, parent_id: string|null, scope: string, experiment_id: string|null}|null $publication */
        $publication = DB::table('projects')
            ->join('publications', 'publications.project_id', '=', 'projects.id')
            ->where('projects.key', $beacon->project)
            ->where('publications.status', PublicationStatus::Published->value)
            ->where('publications.config_version', $beacon->version)
            ->first(['projects.id', 'projects.team_id', 'projects.parent_id', 'publications.scope', 'publications.experiment_id']);

        if ($publication === null) {
            return BeaconResult::Unknown;
        }

        /** @var array{categories?: list<string>, services?: array<string, string>} $scope */
        $scope = json_decode($publication->scope, true);
        $asked = array_diff($scope['categories'] ?? [], [Category::NECESSARY]);
        $choices = (array) $beacon->choices;
        $services = $beacon->services ?? [];
        $inPart = array_filter($services, fn (string $service): bool => ($choices[$scope['services'][$service] ?? ''] ?? null) === false);
        // Only a version that ran a banner experiment has variants (decision 0024).
        $variant = $beacon->variant ?? null;

        if (array_diff(array_keys($choices), $asked) !== [] || $inPart !== $services || ($variant !== null && $publication->experiment_id === null)) {
            return BeaconResult::Invalid;
        }

        $recent = DB::table('consent_records')
            ->where('project_id', $publication->id)
            ->where('created_at', '>=', now()->subMinute())
            ->count();

        if ($recent >= (int) config('crumb.consent.rate_limit')) {
            return BeaconResult::Limited;
        }

        DB::table('consent_records')->insert([
            'id' => (string) Str::ulid(),
            'team_id' => $publication->team_id,
            'project_id' => $publication->id,
            'consent_id' => $beacon->consentId,
            'config_version' => $beacon->version,
            'choices' => json_encode((object) $choices, JSON_THROW_ON_ERROR),
            'services' => $services === [] ? null : json_encode($services, JSON_THROW_ON_ERROR),
            'mode' => $beacon->mode,
            'region' => $beacon->region,
            'gpc' => $beacon->gpc,
            'tc_string' => $beacon->tcString,
            'ac_string' => $beacon->acString ?? null,
            'ip' => $network,
            'browser' => UserAgent::family($userAgent),
            'variant' => $variant,
            'test' => $publication->parent_id !== null,
            'created_at' => now(),
        ]);

        return BeaconResult::Recorded;
    }

    /**
     * Counts one beacon from the network to the project and answers the
     * count of the window, which starts with the network's first beacon and
     * lasts a minute. The first beacon adds the key, every later one
     * increments it: one cache write either way, on Redis and on a shared
     * host's database cache (pruned by `cache:prune-database`).
     */
    private static function networkHits(string $projectKey, string $network): int
    {
        $key = 'crumb:beacon:'.$projectKey.':'.$network;

        return Cache::add($key, 1, 60) ? 1 : (int) Cache::increment($key);
    }

    /**
     * `$defs/Beacon` of docs/contracts/schema.v1.json, checked by hand: a
     * schema validator would cost more per beacon than the rest of the
     * request. BeaconShapeTest keeps the two in step.
     *
     * @phpstan-assert-if-true object{project: string, version: int, consentId: string, choices: stdClass, services?: list<string>, mode: string, region: string|null, gpc: bool, tcString: string|null, acString?: string|null, variant?: string} $beacon
     */
    public static function isBeacon(stdClass $beacon): bool
    {
        $fields = get_object_vars($beacon);
        $required = ['project', 'version', 'consentId', 'choices', 'mode', 'region', 'gpc', 'tcString'];

        $acString = $fields['acString'] ?? null;
        $variant = $fields['variant'] ?? null;
        $services = $fields['services'] ?? null;
        unset($fields['acString'], $fields['variant'], $fields['services']);

        if (array_key_exists('variant', get_object_vars($beacon)) && ! in_array($variant, ['a', 'b'], true)) {
            return false;
        }

        if (array_key_exists('services', get_object_vars($beacon)) && ! self::areServices($services)) {
            return false;
        }

        if (array_diff($required, array_keys($fields)) !== [] || count($fields) !== count($required)) {
            return false;
        }

        if (! $beacon->choices instanceof stdClass) {
            return false;
        }

        foreach (get_object_vars($beacon->choices) as $key => $accepted) {
            if (! is_bool($accepted) || preg_match('/^[a-z][a-z0-9-]{0,31}$/', (string) $key) !== 1) {
                return false;
            }
        }

        return is_string($beacon->project) && preg_match('/^[a-z0-9]{6,32}$/', $beacon->project) === 1
            && is_int($beacon->version) && $beacon->version >= 1
            && is_string($beacon->consentId) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $beacon->consentId) === 1
            && in_array($beacon->mode, ['opt-in', 'opt-out'], true)
            && ($beacon->region === null || (is_string($beacon->region) && preg_match('/^([A-Z]{2}|EEA|US-[A-Z]{2})$/', $beacon->region) === 1))
            && is_bool($beacon->gpc)
            && ($beacon->tcString === null || (is_string($beacon->tcString) && preg_match('/^[A-Za-z0-9_-]+(\.[A-Za-z0-9_-]+)*$/', $beacon->tcString) === 1))
            && ($acString === null || (is_string($acString) && is_string($beacon->tcString) && preg_match('/^2~([1-9][0-9]*(\.[1-9][0-9]*)*)?~dv\.([1-9][0-9]*(\.[1-9][0-9]*)*)?$/', $acString) === 1));
    }

    /** A list of 1 to 200 service keys, none of them twice. */
    private static function areServices(mixed $services): bool
    {
        return is_array($services)
            && $services !== []
            && count($services) <= 200
            && array_filter($services, fn (mixed $key): bool => ! is_string($key) || preg_match('/^[a-z][a-z0-9-]{0,31}$/D', $key) !== 1) === []
            && count(array_unique($services)) === count($services);
    }
}
