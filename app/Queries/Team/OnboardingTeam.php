<?php

declare(strict_types=1);

namespace App\Queries\Team;

use App\Actions\Consent\RollUpConsentRecords;
use App\Data\OnboardingData;
use App\Models\Client;
use App\Models\InstallCheck;
use App\Models\Project;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\NoArgs;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * How far the team is with its first banner, for the guided start on the
 * dashboard: a client, a project, a live version, the snippet found on a
 * site and the first choice in the statistics. For the agency's people who
 * create projects; a client's person joins a team that has them already.
 *
 * @extends Query<NoArgs>
 */
#[ReactiveQuery('teams.onboarding', result: OnboardingData::class)]
final class OnboardingTeam extends Query
{
    public static function args(): string
    {
        return NoArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('create', Project::class);
    }

    public function handle(Data $args): OnboardingData
    {
        $projects = Project::query()->production()->with('livePublication')->oldest()->orderBy('id')->get();
        $live = $projects->first(fn (Project $project): bool => $project->livePublication !== null);
        $current = $live ?? $projects->first();

        return new OnboardingData(
            clients: Client::query()->count(),
            projects: $projects->count(),
            projectId: $current?->id,
            pointerUrl: $current === null ? null : Project::publishUrl()."/p_{$current->key}.js",
            published: $live !== null,
            installed: InstallCheck::query()
                ->get()
                ->contains(fn (InstallCheck $check): bool => collect($check->results)->contains('status', InstallCheck::FOUND)),
            // The statistics, not the records: the table every other figure
            // on the dashboard is read from, rewritten by `consent:rollup`.
            consented: $projects->isNotEmpty() && DB::table(RollUpConsentRecords::TABLE)
                ->whereIn('project_id', $projects->modelKeys())
                ->where('dimension', RollUpConsentRecords::TOTAL)
                ->where('records', '>', 0)
                ->exists(),
        );
    }
}
