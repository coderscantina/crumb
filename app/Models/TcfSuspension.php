<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * TCF switched off by the operator for a publisher who misuses the CMP
 * (TCF Policy, G3): for one project, or for every project of the team when
 * `project_id` is null. Active until lifted; the row keeps who suspended
 * and lifted it and why. The operator's record, so not scoped to the
 * current team.
 *
 * @property string $id
 * @property string $team_id
 * @property string|null $project_id
 * @property string $reason
 * @property string|null $suspended_by
 * @property Carbon|null $lifted_at
 * @property string|null $lifted_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TcfSuspension extends Model
{
    protected $guarded = [];

    /** The suspension that keeps TCF off for the project, if any. */
    public static function activeFor(Project $project): ?self
    {
        return self::query()
            ->whereNull('lifted_at')
            ->where('team_id', $project->team_id)
            ->where(fn (Builder $query) => $query->whereNull('project_id')->orWhere('project_id', $project->id))
            ->orderBy('id')
            ->first();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['lifted_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withoutTeamScope();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function suspender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'suspended_by');
    }
}
