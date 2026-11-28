<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Support\CurrentTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Only the current team's rows. Without a current team (a console command, a
 * job dispatched outside a request) the answer is no rows at all, never
 * every team's: code that works across teams says so with
 * `withoutTeamScope()`.
 *
 * @implements Scope<Model>
 */
final class TeamScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $team = app(CurrentTeam::class)->id();

        $team === null
            ? $builder->whereRaw('1 = 0')
            : $builder->where($model->qualifyColumn('team_id'), $team);
    }
}
