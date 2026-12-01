<?php

declare(strict_types=1);

namespace App\Models;

use App\Actions\Publishing\Compiled;
use App\Enums\PublicationStatus;
use App\Enums\SystemPublication;
use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use stdClass;

/**
 * One publish of a project, or one waiting for the client's approval. The
 * compiled config and locale files are kept as they were approved; the
 * version stamps are set when the files are written. A published row is
 * what visitors of its config version were asked.
 *
 * @phpstan-import-type TcfScope from Compiled
 *
 * @property string $id
 * @property string $team_id
 * @property string $project_id
 * @property PublicationStatus $status
 * @property int|null $config_version
 * @property int|null $scope_version
 * @property stdClass $config `$defs/Config`, decoded as objects so empty maps stay `{}`
 * @property stdClass $locales locale => `$defs/LocaleFile`
 * @property array{categories: array<int, string>, services: array<string, string>, tcf?: TcfScope|null} $scope
 * @property string|null $requested_by
 * @property SystemPublication|null $system why crumb published by itself, null when a person asked
 * @property string|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decline_reason
 * @property array<string, string>|null $catalog service key => catalogue version, for the services from the catalogue
 * @property Carbon|null $published_at
 * @property string|null $experiment_id the banner experiment it ran
 * @property Carbon|null $created_at
 */
#[Fillable(['project_id', 'status', 'config', 'locales', 'scope', 'catalog', 'requested_by'])]
class Publication extends Model
{
    use BelongsToTeam;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PublicationStatus::class,
            'system' => SystemPublication::class,
            'config_version' => 'integer',
            'scope_version' => 'integer',
            'config' => 'object',
            'locales' => 'object',
            'scope' => 'array',
            'catalog' => 'array',
            'decided_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
