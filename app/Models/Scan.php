<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ScanDriver;
use App\Enums\ScanStatus;
use App\Models\Concerns\BelongsToTeam;
use App\Models\Scopes\TeamScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One scan of a project. Its id is the job id of the scanner protocol.
 *
 * @property string $id
 * @property string $team_id
 * @property string $project_id
 * @property ScanDriver $driver
 * @property string $trigger `schedule` or `manual`
 * @property ScanStatus $status
 * @property array<int, string> $pages
 * @property string|null $requested_by
 * @property string|null $installation_id
 * @property Carbon|null $claimed_at
 * @property Carbon|null $finished_at
 * @property array<string, mixed>|null $result
 * @property array<int, array{url: string|null, pass: string|null, message: string}> $errors
 * @property int $violations
 * @property Carbon|null $created_at
 */
#[Fillable(['project_id', 'driver', 'trigger', 'status', 'pages', 'requested_by', 'installation_id', 'claimed_at', 'finished_at', 'result', 'errors', 'violations'])]
class Scan extends Model
{
    use BelongsToTeam;

    public const string SCHEDULE = 'schedule';

    public const string MANUAL = 'manual';

    /** The passes every scan runs (scanner protocol). */
    public const array PASSES = ['no-consent', 'accept-all'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['pages' => '[]', 'errors' => '[]', 'status' => 'queued', 'violations' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'driver' => ScanDriver::class,
            'status' => ScanStatus::class,
            'pages' => 'array',
            'claimed_at' => 'datetime',
            'finished_at' => 'datetime',
            'result' => 'array',
            'errors' => 'array',
            'violations' => 'integer',
        ];
    }

    /** The id as `$defs/Ulid` spells it: Laravel keeps ULIDs lowercase, the protocol uppercase. */
    public function jobId(): string
    {
        return strtoupper($this->id);
    }

    /**
     * The job a driver runs, `$defs/ScanJob`. A test environment's basic
     * auth credentials ride along with the domains they may be sent to.
     *
     * @return array{job: string, project: string, configUrl: string, pages: array<int, string>, maxPages: int, passes: array<int, string>, basicAuth?: array{username: string, password: string, domains: array<int, string>}}
     */
    public function job(): array
    {
        $auth = $this->project->isTest()
            ? ScanSettings::query()->withoutTeamScope()->where('project_id', $this->project_id)->first()?->basic_auth
            : null;

        return [
            'job' => $this->jobId(),
            'project' => $this->project->key,
            'configUrl' => Project::publishUrl()."/p_{$this->project->key}.js",
            'pages' => $this->pages,
            'maxPages' => (int) config('scanner.max_pages'),
            'passes' => self::PASSES,
            ...($auth !== null ? ['basicAuth' => [...$auth, 'domains' => array_values($this->project->domains)]] : []),
        ];
    }

    /**
     * The scan's own project, also where no team is current (a worker's
     * request, a queued job): a scan is only ever reached in its own team.
     *
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withoutGlobalScope(TeamScope::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return HasMany<ScanFinding, $this>
     */
    public function findings(): HasMany
    {
        return $this->hasMany(ScanFinding::class);
    }
}
