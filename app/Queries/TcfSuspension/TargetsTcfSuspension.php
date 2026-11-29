<?php

declare(strict_types=1);

namespace App\Queries\TcfSuspension;

use App\Data\TcfSuspensionTargetData;
use App\Models\TcfSetting;
use App\Models\TcfSuspension;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\Dep;
use Kit\Reactive\NoArgs;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * Every project of the install with TCF on, by team and name: what the
 * operator picks from to suspend a project or its team. Root only, across
 * teams.
 *
 * @extends Query<NoArgs>
 */
#[ReactiveQuery('tcfSuspensions.targets', result: TcfSuspensionTargetData::class, list: true)]
final class TargetsTcfSuspension extends Query
{
    public static function args(): string
    {
        return NoArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('viewAny', TcfSuspension::class);
    }

    /**
     * @return array<int, Dep>
     */
    public function reads(Data $args): array
    {
        return [Dep::table('tcf_settings')];
    }

    public function handle(Data $args): mixed
    {
        // The operator acts across teams.
        return TcfSetting::query()
            ->withoutTeamScope()
            ->where('enabled', true)
            ->with(['project' => fn ($query) => $query->withoutTeamScope()->with('team')])
            ->get()
            ->filter(fn (TcfSetting $setting): bool => $setting->project !== null)
            ->map(fn (TcfSetting $setting): TcfSuspensionTargetData => new TcfSuspensionTargetData(
                projectId: $setting->project->id,
                projectName: $setting->project->name,
                domains: array_values($setting->project->domains),
                teamId: $setting->project->team_id,
                teamName: $setting->project->team->name,
            ))
            ->sortBy([['teamName', 'asc'], ['projectName', 'asc']])
            ->values();
    }
}
