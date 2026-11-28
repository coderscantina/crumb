<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Scopes\TeamScope;
use App\Models\Team;
use App\Support\CurrentTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For every model below a team: a query sees the current team's rows only, a
 * route binding of another team's row is a 404, and a new row lands in the
 * current team unless it names one. The model's table carries `team_id`.
 *
 * @property string|null $team_id
 *
 * @phpstan-ignore trait.unused
 */
trait BelongsToTeam
{
    public static function bootBelongsToTeam(): void
    {
        static::addGlobalScope(new TeamScope);

        static::creating(function (self $model): void {
            $model->team_id ??= app(CurrentTeam::class)->id();
        });
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * Every team's rows. For code that is meant to cross teams: pruning,
     * token-gated public pages, a person's own data export.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeWithoutTeamScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope(TeamScope::class);
    }
}
