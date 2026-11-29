<?php

declare(strict_types=1);

namespace App\Actions\Consent;

use App\Enums\BeaconResult;
use App\Enums\PublicationStatus;
use App\Models\Category;
use App\Support\Hosted;
use App\Support\IpNetwork;
use App\Support\UserAgent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

/**
 * Turns one consent beacon into a consent record (consent model, consent
 * beacon). The body must be a `$defs/Beacon`, for a published config version
 * of an existing project, with choices only for that version's categories.
 * The record keeps the visitor's network and browser family, never the
 * address or the user agent.
 *
 * The beacon path runs on every visitor choice of every client site, so it
 * stays lean: two queries and one insert, written past Eloquent so no model
 * event or reactive invalidation rides along.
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

        /** @var object{id: string, team_id: string, scope: string, experiment_id: string|null}|null $publication */
        $publication = DB::table('projects')
            ->join('publications', 'publications.project_id', '=', 'projects.id')
            ->where('projects.key', $beacon->project)
            ->where('publications.status', PublicationStatus::Published->value)
            ->where('publications.config_version', $beacon->version)
            ->first(['projects.id', 'projects.team_id', 'publications.scope', 'publications.experiment_id']);

        if ($publication === null) {
            return BeaconResult::Unknown;
        }

        /** @var array{categories?: list<string>} $scope */
        $scope = json_decode($publication->scope, true);
        $asked = array_diff($scope['categories'] ?? [], [Category::NECESSARY]);
        $choices = (array) $beacon->choices;

        $variant = $beacon->variant ?? null;

        if (array_diff(array_keys($choices), $asked) !== [] || ($variant !== null && $publication->experiment_id === null)) {
            return BeaconResult::Invalid;
        }

        // Hosted fair use (decision 0013): a team at its retained-records
        // limit records nothing more until the purge makes room.
        if (Hosted::recordLimitReached($publication->team_id)) {
            return BeaconResult::Limited;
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
            'mode' => $beacon->mode,
            'region' => $beacon->region,
            'gpc' => $beacon->gpc,
            'tc_string' => $beacon->tcString,
            'ip' => IpNetwork::of($ip),
            'browser' => UserAgent::family($userAgent),
            'created_at' => now(),
            'variant' => $variant,
        ]);

        return BeaconResult::Recorded;
    }

    /**
     * `$defs/Beacon` of docs/contracts/schema.v1.json, checked by hand: a
     * schema validator would cost more per beacon than the rest of the
     * request. BeaconShapeTest keeps the two in step.
     *
     * @phpstan-assert-if-true object{project: string, version: int, consentId: string, choices: stdClass, mode: string, region: string|null, gpc: bool, tcString: string|null, variant?: string} $beacon
     */
    public static function isBeacon(stdClass $beacon): bool
    {
        $fields = get_object_vars($beacon);
        $required = ['project', 'version', 'consentId', 'choices', 'mode', 'region', 'gpc', 'tcString'];
        $optional = ['variant'];

        if (array_diff($required, array_keys($fields)) !== [] || array_diff(array_keys($fields), $required, $optional) !== []) {
            return false;
        }

        if (array_key_exists('variant', $fields) && ! in_array($fields['variant'], ['a', 'b'], true)) {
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
            && ($beacon->tcString === null || (is_string($beacon->tcString) && preg_match('/^[A-Za-z0-9_-]+(\.[A-Za-z0-9_-]+)*$/', $beacon->tcString) === 1));
    }
}
