<?php

declare(strict_types=1);

namespace App\Queries\Project;

use App\Data\CategoryData;
use App\Data\ProjectArgs;
use App\Data\ProjectServicesData;
use App\Data\ServiceData;
use App\Models\Project;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\Dep;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * A project's categories in display order and its services, for the
 * services editor.
 *
 * @extends Query<ProjectArgs>
 */
#[ReactiveQuery('projects.services', result: ProjectServicesData::class)]
final class ListProjectServices extends Query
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
     * Every project's services share two tables.
     *
     * @return array<int, Dep>
     */
    public function reads(Data $args): array
    {
        return [Dep::eq('categories', 'project_id', $args->projectId), Dep::eq('services', 'project_id', $args->projectId)];
    }

    public function handle(Data $args): ProjectServicesData
    {
        $project = Project::query()->with(['categories', 'services'])->findOrFail($args->projectId);

        return new ProjectServicesData(
            categories: CategoryData::collect($project->categories->all()),
            services: ServiceData::collect($project->services->all()),
        );
    }
}
