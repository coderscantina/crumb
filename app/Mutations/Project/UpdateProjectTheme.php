<?php

declare(strict_types=1);

namespace App\Mutations\Project;

use App\Data\ProjectData;
use App\Data\UpdateProjectThemeArgs;
use App\Models\Project;
use App\Support\Theme;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Sets a project's banner theme: layout, position, tokens, custom CSS and
 * the settings button, within the guardrails of docs/design.md. A theme change never asks
 * visitors again.
 *
 * @extends Mutation<UpdateProjectThemeArgs>
 */
#[ReactiveMutation('projects.updateTheme', result: ProjectData::class)]
final class UpdateProjectTheme extends Mutation
{
    public static function args(): string
    {
        return UpdateProjectThemeArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', Project::query()->findOrFail($args->id));
    }

    public function handle(Data $args): ProjectData
    {
        $theme = $args->theme();

        $violations = Theme::violations($theme);
        if ($violations !== []) {
            throw ValidationException::withMessages($violations);
        }

        $project = $this->lockVersion(Project::query()->findOrFail($args->id), $args->version);

        $project->fill(['theme' => $theme])->save();

        return ProjectData::fromModel($project->load(ProjectData::WITH));
    }
}
