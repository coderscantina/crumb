<?php

declare(strict_types=1);

namespace App\Mutations\Project;

use App\Data\ProjectData;
use App\Data\SetTemplateProjectArgs;
use App\Models\Project;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Makes a project the template its team's new projects start from, or
 * stops it being one. A team has at most one; marking another replaces it.
 *
 * @extends Mutation<SetTemplateProjectArgs>
 */
#[ReactiveMutation('projects.setTemplate', result: ProjectData::class)]
final class SetTemplateProject extends Mutation
{
    public static function args(): string
    {
        return SetTemplateProjectArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('copySettings', Project::query()->findOrFail($args->id));
    }

    public function handle(Data $args): ProjectData
    {
        $project = Project::query()->findOrFail($args->id);
        $team = $this->lock($project->team()->firstOrFail());

        if ($args->template) {
            $team->template_project_id = $project->id;
        } elseif ($team->template_project_id === $project->id) {
            $team->template_project_id = null;
        }
        $team->save();

        return ProjectData::fromModel($project->load(ProjectData::WITH));
    }
}
