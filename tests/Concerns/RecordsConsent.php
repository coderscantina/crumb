<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Enums\PublicationStatus;
use App\Models\Project;
use App\Models\Publication;
use App\Models\Team;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Projects with a published config version, and beacons for them sent the
 * way the runtime sends them: a `text/plain` JSON body from sendBeacon.
 */
trait RecordsConsent
{
    /** A project of the given team whose config version 1 (or more) is live. */
    protected function publishedProject(?Team $team = null, int $versions = 1): Project
    {
        $team ??= Team::factory()->create();
        $project = Project::factory()->create(['team_id' => $team->id]);

        foreach (range(1, $versions) as $version) {
            $publication = new Publication([
                'project_id' => $project->id,
                'status' => PublicationStatus::Published,
                'config' => (object) [],
                'locales' => (object) [],
                'scope' => ['categories' => ['analytics', 'functional', 'marketing', 'necessary'], 'services' => []],
            ]);
            $publication->team_id = $team->id;
            $publication->config_version = $version;
            $publication->scope_version = 1;
            $publication->save();
        }

        return $project;
    }

    /**
     * A valid `$defs/Beacon` for the project's version 1.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function beaconFor(Project $project, array $overrides = []): array
    {
        return [
            'project' => $project->key,
            'version' => 1,
            // A new visitor per beacon: an equal beacon of one visitor is a repeat.
            'consentId' => (string) Str::uuid(),
            'choices' => ['analytics' => true, 'functional' => false, 'marketing' => false],
            'mode' => 'opt-in',
            'region' => 'AT',
            'gpc' => false,
            'tcString' => null,
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>|string  $beacon
     * @param  array<string, string>  $server
     * @return TestResponse<Response>
     */
    protected function sendBeacon(array|string $beacon, string $ip = '203.0.113.77', array $server = []): TestResponse
    {
        $body = is_string($beacon) ? $beacon : json_encode($beacon, JSON_THROW_ON_ERROR);

        return $this->call('POST', '/api/consent', server: [
            'CONTENT_TYPE' => 'text/plain;charset=UTF-8',
            'REMOTE_ADDR' => $ip,
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
            ...$server,
        ], content: $body);
    }
}
