<?php

declare(strict_types=1);

namespace App\Queries\Experiment;

use App\Data\ExperimentData;
use App\Data\ProjectArgs;
use App\Data\ProjectExperimentData;
use App\Models\Experiment;
use App\Models\Project;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\Dep;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * A project's latest banner experiment, for the experiment tab. Its results
 * are in consentRecords.stats.
 *
 * @extends Query<ProjectArgs>
 */
#[ReactiveQuery('experiments.show', result: ProjectExperimentData::class)]
final class ShowExperiment extends Query
{
    public static function args(): string
    {
        return ProjectArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('view', Project::query()->findOrFail($args->projectId));
    }

    /**
     * @return array<int, Dep>
     */
    public function reads(Data $args): array
    {
        return [Dep::eq('experiments', 'project_id', $args->projectId)];
    }

    public function handle(Data $args): ProjectExperimentData
    {
        $experiment = Experiment::query()->where('project_id', $args->projectId)->latest()->orderByDesc('id')->first();

        return new ProjectExperimentData(
            projectId: $args->projectId,
            experiment: $experiment === null ? null : ExperimentData::fromModel($experiment),
        );
    }
}
