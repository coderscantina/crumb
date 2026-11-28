<?php

declare(strict_types=1);

namespace App\Queries\Project;

use App\Data\ProjectArgs;
use App\Data\ProjectData;
use App\Models\Project;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * One project as its editor reads it: settings, policy, theme, text
 * overrides, the live version, a publish waiting for approval and the last
 * install check.
 *
 * @extends Query<ProjectArgs>
 */
#[ReactiveQuery('projects.show', result: ProjectData::class)]
final class ShowProject extends Query
{
    public static function args(): string
    {
        return ProjectArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('view', Project::query()->findOrFail($args->projectId));
    }

    public function handle(Data $args): ProjectData
    {
        return ProjectData::fromModel(Project::query()->with(ProjectData::WITH)->findOrFail($args->projectId));
    }
}
