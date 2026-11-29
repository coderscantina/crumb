<?php

declare(strict_types=1);

namespace App\Mutations\Project;

use App\Actions\Projects\CopyProjectSettings;
use App\Data\CopySettingsProjectArgs;
use App\Data\ProjectData;
use App\Models\Project;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Replaces groups of a project's settings with another project's of the
 * same team, any client. Nothing is published; the project shows
 * unpublished changes, and a changed consent scope asks visitors again on
 * the next publish.
 *
 * @extends Mutation<CopySettingsProjectArgs>
 */
#[ReactiveMutation('projects.copySettings', result: ProjectData::class)]
final class CopySettingsProject extends Mutation
{
    public function __construct(private readonly CopyProjectSettings $copy) {}

    public static function args(): string
    {
        return CopySettingsProjectArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('copySettings', Project::query()->findOrFail($args->id));
        $this->gate($user)->authorize('copySettings', Project::query()->findOrFail($args->sourceId));
    }

    public function handle(Data $args): ProjectData
    {
        $project = $this->lock(Project::query()->findOrFail($args->id));

        $this->copy->execute(Project::query()->findOrFail($args->sourceId), $project, $args->copyGroups());

        return ProjectData::fromModel($project->load(ProjectData::WITH));
    }
}
